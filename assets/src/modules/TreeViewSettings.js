/**
 * @module modules/TreeViewSettings.js
 * @name TreeViewSettings
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

const COMPACT_KEY = 'lizmap-tree-compact';

/**
 * Settings of the layer tree kept in the browser: the compact display, for all the maps,
 * and the expanded groups, per map.
 * @class
 * @name TreeViewSettings
 */
export default class TreeViewSettings {
    /**
     * Create the settings of a map
     * @param {string}  storageKey - the browser storage key of the expanded groups of the map
     * @param {object}  [storage]  - the browser storage, localStorage by default
     */
    constructor(storageKey, storage = globalThis.localStorage) {
        this._storageKey = storageKey;
        this._storage = storage;
    }

    _read(key) {
        try {
            return this._storage?.getItem(key) ?? null;
        } catch (error) {
            console.warn(error);
            return null;
        }
    }

    _write(key, value) {
        try {
            if (value === null) {
                this._storage?.removeItem(key);
            } else {
                this._storage?.setItem(key, value);
            }
        } catch (error) {
            console.warn(error);
        }
    }

    /**
     * Compact display of the tree
     * @type {boolean}
     */
    get compact() {
        return this._read(COMPACT_KEY) === 'true';
    }

    set compact(value) {
        this._write(COMPACT_KEY, value ? 'true' : null);
    }

    /**
     * Expanded state of the groups saved for the map: group name => expanded
     * @type {{[name: string]: boolean}}
     */
    get expandedGroups() {
        try {
            const saved = JSON.parse(this._read(this._storageKey) || '{}');
            return (saved && typeof saved === 'object' && !Array.isArray(saved)) ? saved : {};
        } catch (error) {
            console.warn(error);
            return {};
        }
    }

    /**
     * Save the expanded state of the groups
     * @param {Array<{name: string, expanded: boolean}>} groups - the groups of the tree
     */
    saveExpandedGroups(groups) {
        const expanded = {};
        for (const group of groups) {
            expanded[group.name] = !!group.expanded;
        }
        this._write(this._storageKey, JSON.stringify(expanded));
    }

    /**
     * Apply the saved expanded state to the groups
     * @param {Array<{name: string, expanded: boolean}>} groups - the groups of the tree
     */
    restoreExpandedGroups(groups) {
        const saved = this.expandedGroups;
        for (const group of groups) {
            if (Object.hasOwn(saved, group.name)) {
                group.expanded = !!saved[group.name];
            }
        }
    }
}
