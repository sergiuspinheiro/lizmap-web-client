<?php

/**
 * What a layer says about a parcel, in the report of a location plan.
 *
 * @author    3liz
 * @copyright 2026 3liz
 *
 * @see      http://3liz.com
 *
 * @license Mozilla Public License : http://www.mozilla.org/MPL/
 */

namespace Lizmap\LocationPlan;

use Lizmap\Request\SiteInfo;

class LayerReport
{
    /**
     * The result of a layer: the zones covering the parcel, from the largest
     * part to the smallest one.
     *
     * The features which only touch the limit of the parcel do not apply to it.
     * The features with the same attributes are the same zone in several parts.
     *
     * @param array $layer  the layer, from SiteInfo::layers()
     * @param array $result the result of OverlayRequest::intersect()
     * @param array $keys   the primary key fields
     * @param float $total  the area of the parcel in m², 0 for a point
     *
     * @return array the result of SiteInfo::result(), with the measures of each zone (area, percent
     *               and parts) and the share of the parcel covered by the layer (percent)
     */
    public static function make(array $layer, array $result, array $keys, $total): array
    {
        $features = array_values(array_filter($result['features'] ?? array(), static function ($feature) use ($total) {
            return $total <= 0 || $feature['area'] !== null;
        }));
        $report = SiteInfo::result($layer, array('features' => $features) + $result, $keys);

        $zones = array();
        foreach ($report['features'] as $index => $attributes) {
            $key = (string) json_encode($attributes);
            $zones[$key] ??= array('attributes' => $attributes, 'area' => 0, 'parts' => 0);
            $zones[$key]['area'] += $features[$index]['area'] ?? 0;
            ++$zones[$key]['parts'];
        }
        usort($zones, static function ($a, $b) {
            return $b['area'] <=> $a['area'];
        });

        $report['features'] = array_column($zones, 'attributes');
        $report['measures'] = array_map(static function ($zone) use ($total) {
            return array(
                'area' => $total > 0 ? $zone['area'] : null,
                'percent' => self::percent($zone['area'], $total),
                'parts' => $zone['parts'],
            );
        }, $zones);
        $report['percent'] = $zones ? self::percent(array_sum(array_column($zones, 'area')), $total) : null;

        return $report;
    }

    /**
     * @param float $area
     * @param float $total
     *
     * @return null|float the share of the total, null for a point
     */
    protected static function percent($area, $total)
    {
        return $total > 0 ? round(min(100, $area / $total * 100), 2) : null;
    }
}
