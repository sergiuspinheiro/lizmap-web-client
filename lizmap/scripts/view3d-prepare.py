#!/usr/bin/env python3
"""Prepare the elevation data of the 3D view of the maps.

It reads the files of the LiDAR survey of the DGT (or any other source): the
terrain model (MDT), the surface model (MDS), the map of the buildings and the
point cloud. It writes in a folder the files that Lizmap reads by small parts:

    info.json          coordinate system, extent and content of the folder
    terrain.tif        terrain model, Cloud Optimized GeoTIFF
    surface.tif        surface model, Cloud Optimized GeoTIFF
    buildings/x_y.json buildings by square of 1 km, with their height
    points.copc.laz    point cloud, Cloud Optimized Point Cloud

The values and the resolution of the models are not changed. The height of a
building is the 75th percentile, inside its outline, of the difference between
the surface and the terrain. It is drawn from the lowest elevation of the
terrain to the 75th percentile of the surface.

On Ubuntu or Debian: apt install python3-gdal python3-numpy gdal-bin
For the point cloud only: apt install pdal

Example, after the download of the files with the QGIS plugin "DGT CDD Downloader":

    python3 lizmap/scripts/view3d-prepare.py --terrain MDT-50cm/ --surface MDS-50cm/ \\
        --buildings MConst_LiDAR2024_PTcont.gpkg --points LAZ/ /srv/lizmap-3d

Then set the folder in the administration of Lizmap, page Modules.
"""

import argparse
import glob
import json
import os
import shutil
import subprocess
import sys

import numpy as np
from osgeo import gdal, ogr, osr

gdal.UseExceptions()
ogr.UseExceptions()

TILE = 1000
MARGIN = 150
MIN_HEIGHT = 1.0


def files(path, extensions):
    """The files of a folder and its subfolders, or the file itself."""
    if os.path.isfile(path):
        return [path]
    found = [f for f in glob.glob(os.path.join(path, '**', '*'), recursive=True)
             if f.lower().endswith(extensions)]
    # The last one is on top: the corrected files of the DGT end with _v01, _v02
    found.sort(key=os.path.basename)
    if not found:
        sys.exit(f'No file {", ".join(extensions)} in {path}')
    return found


def mosaic(path, name):
    """All the files of a model as one image, without copying them."""
    names = files(path, ('.tif', '.tiff'))
    print(f'{name}: {len(names)} file(s)', flush=True)
    dataset = gdal.BuildVRT(f'/vsimem/{name}.vrt', names)
    if dataset is None or dataset.RasterXSize == 0:
        sys.exit(f'The files of {path} cannot be read together')
    dataset.FlushCache()
    return dataset


def extent(dataset):
    left, xres, _, top, _, yres = dataset.GetGeoTransform()
    return [left, top + yres * dataset.RasterYSize, left + xres * dataset.RasterXSize, top]


def write_cog(dataset, path):
    print(f'Writing {path}', flush=True)
    part = path + '.part.tif'
    gdal.Translate(part, dataset, format='COG', creationOptions=[
        'COMPRESS=DEFLATE', 'PREDICTOR=YES', 'BLOCKSIZE=512', 'OVERVIEW_RESAMPLING=AVERAGE',
        'BIGTIFF=IF_SAFER', 'NUM_THREADS=ALL_CPUS'])
    os.replace(part, path)


def read_window(dataset, bounds):
    """The values of a model in an extent, NaN where there is none."""
    left, xres, _, top, _, yres = dataset.GetGeoTransform()
    x0 = max(0, int((bounds[0] - left) / xres))
    y0 = max(0, int((bounds[3] - top) / yres))
    x1 = min(dataset.RasterXSize, int(np.ceil((bounds[2] - left) / xres)))
    y1 = min(dataset.RasterYSize, int(np.ceil((bounds[1] - top) / yres)))
    if x1 <= x0 or y1 <= y0:
        return None, None
    band = dataset.GetRasterBand(1)
    values = band.ReadAsArray(x0, y0, x1 - x0, y1 - y0).astype('float32')
    nodata = band.GetNoDataValue()
    if nodata is not None:
        values[values == np.float32(nodata)] = np.nan
    return values, (left + x0 * xres, xres, 0, top + y0 * yres, 0, yres)


def rounded(coordinates):
    if isinstance(coordinates[0], (int, float)):
        return [round(coordinates[0], 2), round(coordinates[1], 2)]
    return [rounded(item) for item in coordinates]


def write_buildings(path, terrain, surface, srs, folder):
    """The buildings by square, the ones of a square being the ones with their centre in it."""
    source = ogr.Open(path)
    layer = max((source.GetLayer(i) for i in range(source.GetLayerCount())), key=lambda item: item.GetFeatureCount())
    if layer.GetSpatialRef() is None or not layer.GetSpatialRef().IsSame(srs):
        sys.exit('The buildings must have the coordinate system of the models: reproject them first')
    part = folder + '.part'
    shutil.rmtree(part, ignore_errors=True)
    os.makedirs(part)

    bounds = extent(terrain)
    total = 0
    tiles = 0
    for tx in range(int(bounds[0] // TILE), int(bounds[2] // TILE) + 1):
        for ty in range(int(bounds[1] // TILE), int(bounds[3] // TILE) + 1):
            square = (tx * TILE, ty * TILE, (tx + 1) * TILE, (ty + 1) * TILE)
            layer.SetSpatialFilterRect(*square)
            memory = ogr.GetDriverByName('MEM').CreateDataSource('')
            target = memory.CreateLayer('buildings', srs)
            target.CreateField(ogr.FieldDefn('n', ogr.OFTInteger))
            geometries = []
            for feature in layer:
                geometry = feature.GetGeometryRef()
                if geometry is None:
                    continue
                x0, x1, y0, y1 = geometry.GetEnvelope()
                if (x0 + x1) / 2 // TILE != tx or (y0 + y1) / 2 // TILE != ty:
                    continue
                geometry = geometry.Clone()
                geometry.FlattenTo2D()
                geometries.append(geometry)
                item = ogr.Feature(target.GetLayerDefn())
                item.SetField('n', len(geometries))
                item.SetGeometry(geometry)
                target.CreateFeature(item)
            if not geometries:
                continue
            around = (square[0] - MARGIN, square[1] - MARGIN, square[2] + MARGIN, square[3] + MARGIN)
            ground, transform = read_window(terrain, around)
            roof, roof_transform = read_window(surface, around)
            if ground is None or roof is None:
                continue
            features = heights(target, srs, geometries, ground, transform, roof, roof_transform)
            if features:
                tiles += 1
                total += len(features)
                with open(os.path.join(part, f'{tx}_{ty}.json'), 'w', encoding='utf-8') as output:
                    json.dump({'type': 'FeatureCollection', 'features': features}, output, separators=(',', ':'))
    shutil.rmtree(folder, ignore_errors=True)
    os.replace(part, folder)
    print(f'{total} buildings in {tiles} squares', flush=True)
    return total


def percentiles(layer, srs, count, values, transform, percentile):
    """A percentile of the values of a model inside each building."""
    mask = gdal.GetDriverByName('MEM').Create('', values.shape[1], values.shape[0], 1, gdal.GDT_Int32)
    mask.SetGeoTransform(transform)
    mask.SetProjection(srs.ExportToWkt())
    gdal.RasterizeLayer(mask, [1], layer, options=['ATTRIBUTE=n', 'ALL_TOUCHED=FALSE'])
    numbers = mask.ReadAsArray().ravel()
    values = values.ravel()
    inside = np.flatnonzero((numbers > 0) & ~np.isnan(values))
    inside = inside[np.argsort(numbers[inside], kind='stable')]
    result = np.full(count + 1, np.nan)
    if len(inside):
        ids, starts = np.unique(numbers[inside], return_index=True)
        for number, group in zip(ids, np.split(values[inside], starts[1:])):
            result[number] = np.percentile(group, percentile)
    return result


def on_grid(values, transform, shape, target):
    """The values at the pixels of another grid: the two models can have different ones."""
    columns = np.floor((target[0] + (np.arange(shape[1]) + 0.5) * target[1] - transform[0]) / transform[1]).astype(int)
    rows = np.floor((target[3] + (np.arange(shape[0]) + 0.5) * target[5] - transform[3]) / transform[5]).astype(int)
    return values[np.clip(rows, 0, values.shape[0] - 1)[:, None], np.clip(columns, 0, values.shape[1] - 1)]


def heights(layer, srs, geometries, ground, transform, roof, roof_transform):
    above = roof - on_grid(ground, transform, roof.shape, roof_transform)
    height = percentiles(layer, srs, len(geometries), above, roof_transform, 75)
    base = percentiles(layer, srs, len(geometries), ground, transform, 0)
    top = percentiles(layer, srs, len(geometries), roof, roof_transform, 75)
    features = []
    for number, geometry in enumerate(geometries, 1):
        # No data, or demolished since the survey
        if np.isnan(base[number]) or np.isnan(height[number]) or height[number] < MIN_HEIGHT:
            continue
        shape = json.loads(geometry.ExportToJson())
        features.append({
            'type': 'Feature',
            'geometry': {'type': shape['type'], 'coordinates': rounded(shape['coordinates'])},
            # Ground, height to draw from it, and height above the terrain
            'properties': {
                'z': round(float(base[number]), 2),
                'h': round(float(top[number] - base[number]), 2),
                'a': round(float(height[number]), 2),
            },
        })
    return features


def write_points(path, output):
    names = files(path, ('.laz', '.las'))
    print(f'Points: {len(names)} file(s), this can be long', flush=True)
    part = output.replace('.copc.laz', '.part.copc.laz')
    if shutil.which('untwine'):
        # Made for the large point clouds
        subprocess.run(['untwine', '--files=' + ','.join(names), '--output_dir=' + part], check=True)
    elif shutil.which('pdal'):
        # LAS 1.4 is needed, whatever the version of the files
        pipeline = json.dumps(names + [{'type': 'writers.copc', 'filename': part}])
        subprocess.run(['pdal', 'pipeline', '--stdin'], input=pipeline, text=True, check=True)
    else:
        sys.exit('Install pdal or untwine to prepare the points')
    os.replace(part, output)


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument('--terrain', required=True, help='terrain model (MDT): a GeoTIFF file or a folder of them')
    parser.add_argument('--surface', help='surface model (MDS): a GeoTIFF file or a folder of them')
    parser.add_argument('--buildings', help='outlines of the buildings: GeoPackage or Shapefile, needs --surface')
    parser.add_argument('--points', help='point cloud: a LAZ file or a folder of them')
    parser.add_argument('--source', default='Direção-Geral do Território, LiDAR 2024', help='source written on the 3D view')
    parser.add_argument('output', help='folder to write, read by the web server')
    args = parser.parse_args()
    if args.buildings and not args.surface:
        parser.error('--buildings needs --surface')

    os.makedirs(args.output, exist_ok=True)
    terrain = mosaic(args.terrain, 'terrain')
    srs = osr.SpatialReference(wkt=terrain.GetProjection())
    srs.SetAxisMappingStrategy(osr.OAMS_TRADITIONAL_GIS_ORDER)
    if not srs.IsProjected():
        sys.exit('The terrain model needs a projected coordinate system, in metres')
    srs.AutoIdentifyEPSG()
    code = srs.GetAuthorityCode(None)
    if not code:
        sys.exit('The coordinate system of the terrain model has no EPSG code')
    surface = mosaic(args.surface, 'surface') if args.surface else None

    write_cog(terrain, os.path.join(args.output, 'terrain.tif'))
    if surface:
        if not osr.SpatialReference(wkt=surface.GetProjection()).IsSame(srs, ['IGNORE_DATA_AXIS_TO_SRS_AXIS_MAPPING=YES']):
            sys.exit('The two models must have the same coordinate system')
        write_cog(surface, os.path.join(args.output, 'surface.tif'))
    count = 0
    if args.buildings:
        count = write_buildings(args.buildings, terrain, surface, srs, os.path.join(args.output, 'buildings'))
    if args.points:
        write_points(args.points, os.path.join(args.output, 'points.copc.laz'))

    # Last: the folder is not used without it
    info = {
        'crs': f'EPSG:{code}',
        'proj4': srs.ExportToProj4(),
        'extent': [round(value, 3) for value in extent(terrain)],
        'resolution': abs(terrain.GetGeoTransform()[1]),
        'buildings': count,
        'source': args.source,
    }
    with open(os.path.join(args.output, 'info.json'), 'w', encoding='utf-8') as output:
        json.dump(info, output, ensure_ascii=False, indent=2)
    print(json.dumps(info, ensure_ascii=False))


if __name__ == '__main__':
    main()
