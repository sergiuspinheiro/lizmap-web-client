#!/usr/bin/env bash
#
# Generate the WMTS cache of the layers listed in a file, e.g. every night
# with cron, so that the orthophotos and the base layers are displayed at
# once and QGIS Server is not asked for them while users work.
#
# Only the layers having the "Cache" option in the Lizmap plugin of QGIS are
# cached (the "Server side cache" of the layer, with its expiration).
#
# Usage:
#   lizmap/scripts/wmts-seed.sh [file]       file: lizmap/var/config/wmts-seed.conf by default
#   lizmap/scripts/wmts-seed.sh --dry-run    count the tiles without generating them
#
# The file has one line by layer, the fields separated by spaces:
#   repository project layers TileMatrixSet zoom-min zoom-max [bbox]
# - layers: one layer name, several separated by commas, or *
# - TileMatrixSet: the CRS of the map, e.g. EPSG:3763
# - bbox: optional, xmin,ymin,xmax,ymax in the CRS, to cache the municipality only
# Lines starting with # are ignored. See wmts-seed.conf.dist.
#
# Example of crontab of the user of the web server (www-data), at 2 a.m.:
#   0 2 * * * /var/www/lizmap/lizmap/scripts/wmts-seed.sh >> /var/log/lizmap-wmts-seed.log 2>&1

set -euo pipefail

LIZMAP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DRY_RUN=""
CONF="$LIZMAP_DIR/var/config/wmts-seed.conf"

for arg in "$@"; do
    case "$arg" in
        --dry-run) DRY_RUN="--dry-run" ;;
        -h|--help) sed -n '2,23p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
        *) CONF="$arg" ;;
    esac
done

if [ ! -f "$CONF" ]; then
    echo "File not found: $CONF (copy lizmap/scripts/wmts-seed.conf.dist)" >&2
    exit 1
fi

# One run at a time: a long night run must not be started twice
exec 9>"$LIZMAP_DIR/var/wmts-seed.lock"
if ! flock -n 9; then
    echo "$(date '+%F %T') another seeding is running, stop" >&2
    exit 0
fi

status=0
while read -r repository project layers matrix zmin zmax bbox; do
    case "$repository" in ''|'#'*) continue ;; esac
    echo "$(date '+%F %T') $repository/$project $layers $matrix $zmin-$zmax ${bbox:-}"
    args=(wmts:cache:seed "$repository" "$project" "$layers" "$matrix" "$zmin" "$zmax")
    if [ -n "${bbox:-}" ]; then
        args+=(--bbox="$bbox")
    fi
    if [ -n "$DRY_RUN" ]; then
        args+=("$DRY_RUN")
    fi
    if ! php "$LIZMAP_DIR/console.php" "${args[@]}"; then
        echo "$(date '+%F %T') error for $repository/$project $layers" >&2
        status=1
    fi
done < "$CONF"
echo "$(date '+%F %T') end"
exit $status
