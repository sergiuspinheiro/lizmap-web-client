#!/bin/sh
SCRIPTDIR=$(dirname $0)

USER="$1"
GROUP="$2"

if [ "$USER" = "" ]; then
    USER="www-data"
fi

if [ "$GROUP" = "" ]; then
    GROUP="www-data"
fi

VARDIR="$SCRIPTDIR/../var"
WWWDIR="$SCRIPTDIR/../www"

DIRS="$VARDIR/config $VARDIR/db $VARDIR/log $VARDIR/themes $VARDIR/overloads"
DIRS="$DIRS $VARDIR/mails $VARDIR/uploads $VARDIR/lizmap-theme-config $VARDIR/documents $VARDIR/location-plans $VARDIR/geoip"
DIRS="$DIRS $SCRIPTDIR/../../temp/lizmap $WWWDIR/cache/ $WWWDIR/document/ $WWWDIR/live/"

# Documents linked to the data (administration), created on an existing installation
mkdir -p "$VARDIR/documents" "$VARDIR/location-plans" "$VARDIR/geoip"

chown -R $USER:$GROUP $DIRS
chmod -R ug+w $DIRS
