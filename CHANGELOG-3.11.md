# Changelog Lizmap 3.11

<!--
Format from https://keepachangelog.com/en/1.0.0/
added, fixed, changed, removed, deprecated, security
with some extra keywords: backend, tests, test, translation, funders, important
-->

## Unreleased

### Funders

### Important

### Added

* Administration - Statistics of the detailed log: charts by subject, repository, map, user, date and hour for a chosen period, with a choice of chart types and colors and the download of each one as an image, a report to print, to save in PDF or to download in DOCX and ODT with tables which can be changed, with the parts chosen, the export of the filtered records, and a map of the places of the IP addresses when the log has them. The addresses are located on the server, with a file installed by the command `logs:geoip`. The current day is never compared as if it were over, the days of the week and the hours are averages, the places are grouped by region or country, the charts can be stacked by subject or compared with the period before, drawn as a calendar or as tiles, with their bars from the left or from the base, and the page lists the maps nobody opened and sums up the period in sentences
* Guide of the optional modules in the administration: for each module, what it gives, where it is, how to set it up and what is missing, with the check of a map telling which layers are used and how to correct the other ones. The pages to write the participations, the alerts and the story maps explain each step and each field
* Single search box: the search of the map also finds parcels by fiscal article, addresses of a layer, parcels of the Portuguese cadastre by identifier, and coordinates in PT-TM06 or in degrees. Enabled in the administration
* Location plan with the constraints: from a parcel clicked or drawn, one numbered PDF with print layouts of the project at a fixed scale and the report of the polygon layers covering the parcel. Enabled in the administration, for the projects with print layouts whose name starts with `planta_`
* 3D view: the map over the terrain or the surface, with the buildings and their heights, the LiDAR points, the elevation of a place and profiles. Enabled in the administration, with elevation data prepared by `lizmap/scripts/view3d-prepare.py` from terrain and surface models, buildings and point clouds, e.g. the ones of the Portuguese DGT
* Administration of the modules: choose the groups and the users who can use each module
* Areas reached in X minutes: in the overlay analysis, from a place, the areas reached on foot, by bicycle or by car, and what the layers have in them. Enabled in the administration, with a routing service: Valhalla on your server or openrouteservice
* AI assistant - Filter a layer of the map with a question, e.g. "parcels over 2 ha of 2020". The assistant only chooses fields, operators and values, which are checked by the server, and the conditions understood are shown with the number of features found. Available where the assistant is enabled
* Guided tour: at the first use of a map, a short tour of the search, the layers, the map and the tools. Enabled in the administration
* Saved map views: a connected user can share a view with a user or a group, and the views keep the extent and the layers shown. Enabled in the administration
* List of neighbours: in the overlay analysis, from a parcel clicked, drawn or selected, the features of a layer up to a distance, to print or in CSV. Enabled in the administration, and kept for the connected users by default
* Story maps: pages telling a story in steps, each one with a view of a Lizmap map, enabled in the administration and written in an editor by the groups with the new right "Write story maps"
* Public participation: the visitors write about a place of a map, and their contribution is public only after the moderation, with an answer. Enabled in the administration, managed by the groups with the new right "Manage the participations and moderate the contributions", with an export in CSV and GeoJSON
* Alerts by email: a visitor chooses a zone and themes, confirms by email, and receives the features added there since. Enabled in the administration, the layers are chosen by the groups with the new right "Manage the alerts by email", and the emails are sent by the command `alerts:send`
* "What applies here?" page: a simple page for each map, enabled in the administration, to search a place or click on the map and read which polygon layers cover it
* Edition - Support QGIS dynamic default-value expressions in edit forms, including geometry-based (`$x`, `$y`, `$area`, `$length`, `$geometry`) and field-referencing expressions (e.g. `"firstname" || ' ' || "lastname"`). Defaults are re-evaluated when the geometry is drawn/edited and when a referenced field changes, honoring QGIS's `applyOnUpdate` flag.
* Dataviz - A click on a bar, a slice or a bin of a chart filters its layer in the map and the other charts of this layer, in addition to the other filters. A second click removes the filter. Counters give the number of features in the map area. Disabled by default, to be enabled in the administration (Modules)
* Dataviz - Each trace can have its own name, unit, aggregation, value axis, and type to combine bars and lines in the same chart
* Dataviz - Display the values of all the traces when hovering a bar or a scatter chart with several traces
* Dataviz - Reverse the value axis of a trace, for example for rain bars hanging from the top
* Map - A north arrow is displayed once the map has been rotated: a click resets the rotation, a long press locks it
* Print - The measures of the drawn geometries are printed
* Draw - New "Fill an area" tool in the snapping panel: click inside an area closed by lines to draw its polygon. The lines are the features of the snapping layers (the drawings included); the gaps smaller than the closing tolerance, in pixels or meters, are closed and the free ends are shown when the area is not closed.

### Changed

* Administration - Emptying the logs asks to type a word in a confirmation page telling how many lines are lost, is written in the administration log, and can be disabled for everybody
* Dataviz - Light theme by default for the panel, when the project does not choose one
* Public participation: an email tells the moderators that contributions are waiting, at most once by hour; the moderation has a search, a filter by subject, and decisions about several contributions at once, and tells when somebody else already decided; the text typed is not lost when the page is reloaded, and the address to follow the contribution can be copied
* Alerts by email: an email proposes to renew a subscription 30 days before its end; the command `alerts:send` only reads the layers again for the subscriptions with something new near them
* Location plan: a page open to everybody checks that a document was made by the site and was not changed
* The links of the header are computed once by minute for the visitors, instead of opening all the maps for each page
* Public participation: the managers choose how long the contributions are kept, without a deadline by default, as the history of the participation. What is not public (refused contributions, original text of the edited ones) can have its own deadline
* Personal data of the modules: the views, files, services and bookmarks of a user are deleted with the account; the temporary location plans, the alerts never confirmed and the contributions at the end of their time are deleted by the pages, at most once by hour, or by the command `modules:clean`; each list of neighbours asked is in the Lizmap log; the views are shared without the services having a key in their address
* Small screens: on a phone, the pages "What applies here?", alerts by email and public participation have the map between the search and the answer, and scroll to the answer when a place is chosen; the panels of the map leave a part of the map visible; the links of the home page to these pages have their own line; the administration of the modules has one field under the other
* Embedded maps: a page with a map in an iframe does not scroll to the map any more when it loads or moves

### Fixed

* Filter - Switching layer in the form filter panel no longer clears the filter applied to other layers (#6772)

### Backend
