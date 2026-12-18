/**
 * @module modules/TreeFilter.js
 * @name TreeFilter
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

/**
 * Normalize a text for the search: lower case, without accents
 * @param {string} text - the text
 * @returns {string} the normalized text
 */
export function normalizeSearchText(text) {
    return String(text ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}

/**
 * Title of a tree item: layer, group, external group or external layer
 * @param {object} item - the tree item state
 * @returns {string} the title
 */
export function treeItemTitle(item) {
    return item.layerConfig?.title ?? item.wmsTitle ?? item.name ?? '';
}

/**
 * The tree item has children: group or external group
 * @param {object} item - the tree item state
 * @returns {boolean} the item is a group
 */
function isGroup(item) {
    return item.type === 'group' || item.type === 'ext-group';
}

/**
 * Filter of the layer tree: the items to display for a searched text
 * and, if asked, only the checked layers.
 * @class
 * @name TreeFilter
 */
export default class TreeFilter {
    /**
     * Create the filter; apply it to the tree to know the items to display
     * @param {object}  options             - the filter options
     * @param {string}  [options.text]      - the searched text, in the titles of the layers and groups
     * @param {boolean} [options.onlyChecked] - display only the checked layers
     */
    constructor({ text = '', onlyChecked = false } = {}) {
        this._text = normalizeSearchText(text);
        this._onlyChecked = !!onlyChecked;
        // Items to display
        this._shown = new Set();
        // Groups to display expanded, because they contain results
        this._opened = new Set();
    }

    /**
     * The filter hides some items
     * @type {boolean}
     */
    get active() {
        return this._text !== '' || this._onlyChecked;
    }

    /**
     * Compute the items to display in the tree
     * @param {object} root - the root of the layer tree
     * @returns {TreeFilter} the filter
     */
    apply(root) {
        this._shown.clear();
        this._opened.clear();
        if (this.active) {
            for (const item of root.children) {
                this._visit(item, false);
            }
        }
        return this;
    }

    /**
     * Visit an item and its children
     * @param {object}  item          - the tree item
     * @param {boolean} parentMatches - the title of a parent group contains the searched text
     * @returns {boolean} the item is displayed
     */
    _visit(item, parentMatches) {
        const matches = parentMatches || this._matchesText(item);
        if (isGroup(item)) {
            let shown = false;
            for (const child of item.children) {
                // Do not stop at the first result: all the children are visited
                shown = this._visit(child, matches) || shown;
            }
            if (shown) {
                this._shown.add(item);
                this._opened.add(item);
            } else if (matches && !this._onlyChecked) {
                this._shown.add(item);
            }
            return shown || this._shown.has(item);
        }
        const shown = matches && (!this._onlyChecked || item.checked);
        if (shown) {
            this._shown.add(item);
        }
        return shown;
    }

    /**
     * The title of the item contains the searched text
     * @param {object} item - the tree item
     * @returns {boolean} the title matches
     */
    _matchesText(item) {
        return this._text === '' || normalizeSearchText(treeItemTitle(item)).includes(this._text);
    }

    /**
     * The item is displayed in the tree
     * @param {object} item - the tree item
     * @returns {boolean} the item is displayed
     */
    isShown(item) {
        return !this.active || this._shown.has(item);
    }

    /**
     * The group is displayed expanded: it is expanded or it contains results
     * @param {object} group - the group
     * @returns {boolean} the group is expanded
     */
    isExpanded(group) {
        return group.expanded || (this.active && this._opened.has(group));
    }
}
