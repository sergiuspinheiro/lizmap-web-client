/**
 * @module modules/MapFileDrop.js
 * @name MapFileDrop
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { mainLizmap } from './Globals.js';

/**
 * Does the drag carry files from the computer?
 * @param {DragEvent} e - the drag event
 * @returns {boolean} true for files
 */
function hasFiles(e) {
    return Array.from(e.dataTransfer?.types || []).includes('Files');
}

/**
 * Where the files dropped on the map go: in the drawing when its panel is
 * open, else as layers in the catalog import, else in the drawing.
 * @returns {string|null} 'draw', 'catalog' or null when the map can't import files
 */
export function mapDropTarget() {
    const drawAvailable = !!document.getElementById('button-draw') && !!mainLizmap.digitizing;
    if (drawAvailable && mainLizmap.digitizing.isActive) {
        return 'draw';
    }
    if (document.querySelector('lizmap-catalog')) {
        return 'catalog';
    }
    return drawAvailable ? 'draw' : null;
}

/**
 * Import the files dropped on the map
 * @param {FileList} files - the files
 * @param {string} target - 'draw' or 'catalog'
 */
function importDroppedFiles(files, target) {
    if (target === 'catalog') {
        const catalog = document.querySelector('lizmap-catalog');
        catalog.showImport();
        catalog.importFiles(files);
        return;
    }
    if (!mainLizmap.digitizing.isActive) {
        document.getElementById('button-draw').click();
    }
    const element = document.querySelector('lizmap-digitizing[context="draw"][import-export]');
    if (element) {
        element.importFiles(files);
    } else {
        mainLizmap.digitizing.importFiles(files);
    }
}

/**
 * Files dragged from the computer can be dropped anywhere on the map: a
 * message on the map says where they will be imported.
 */
export function initMapFileDrop() {
    const viewport = mainLizmap.map?.getViewport();
    if (!viewport) {
        return;
    }
    const overlay = document.createElement('div');
    overlay.className = 'map-file-drop hide';
    overlay.innerHTML = '<span class="map-file-drop-text"></span>';
    viewport.appendChild(overlay);

    const hide = () => overlay.classList.add('hide');

    document.addEventListener('dragover', (e) => {
        if (!hasFiles(e)) {
            return;
        }
        if (!viewport.contains(e.target)) {
            hide();
            return;
        }
        // Do not let the browser open the file instead of the map
        e.preventDefault();
        const target = mapDropTarget();
        if (!target) {
            e.dataTransfer.dropEffect = 'none';
            hide();
            return;
        }
        e.dataTransfer.dropEffect = 'copy';
        overlay.querySelector('.map-file-drop-text').textContent =
            lizDict[target === 'draw' ? 'map.drop.files.draw' : 'map.drop.files.catalog'];
        overlay.classList.remove('hide');
    });
    document.addEventListener('dragleave', (e) => {
        // Leaving the window or the map
        if (!e.relatedTarget || !viewport.contains(e.relatedTarget)) {
            hide();
        }
    });
    document.addEventListener('dragend', hide);
    document.addEventListener('drop', (e) => {
        hide();
        if (e.defaultPrevented || !hasFiles(e) || !viewport.contains(e.target)) {
            return;
        }
        const target = mapDropTarget();
        if (!target) {
            return;
        }
        e.preventDefault();
        importDroppedFiles(e.dataTransfer.files, target);
    });
}
