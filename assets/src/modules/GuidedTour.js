/**
 * @module modules/GuidedTour.js
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

/** Key of the browser storage: the tour was seen or refused */
const STORAGE_KEY = 'lizmap-guided-tour';

/** Space between the card, its target and the sides of the window, in pixels */
const GAP = 12;

/**
 * A step of the tour
 * @typedef {object} TourStep
 * @property {string} id - the id of the step, in the keys of its texts
 * @property {string[]} targets - the selectors of the element shown, the first visible one is used
 */

/**
 * The steps of the tour. A step without a visible target is left out:
 * the maps do not all have the same tools.
 * @type {ReadonlyArray<TourStep>}
 */
export const TOUR_STEPS = Object.freeze([
    { id: 'search', targets: ['#nominatim-search'] },
    // On a small screen, the panel is closed and the menu is behind its button
    { id: 'layers', targets: ['#switcher-layers-container', '#button-switcher', '#menuToggle'] },
    { id: 'map', targets: ['#newOlMap'] },
    { id: 'tools', targets: ['#mapmenu', '#menuToggle'] },
    { id: 'help', targets: ['#button-metadata', '#menuToggle'] },
]);

/**
 * The steps which can be shown, with their target
 * @param {ReadonlyArray<TourStep>} steps - the steps
 * @param {(selector: string) => ?object} findVisible - gives the visible element of a selector, or null
 * @returns {Array<{id: string, target: object}>} the steps
 */
export function availableSteps(steps, findVisible) {
    return steps.flatMap(({ id, targets }) => {
        for (const selector of targets) {
            const target = findVisible(selector);
            if (target) {
                return [{ id, target }];
            }
        }
        return [];
    });
}

/**
 * The place of the card: beside its target, where there is enough space, else
 * in the middle of the window, over it
 * @param {{left: number, top: number, right: number, bottom: number}} target - the target, in the window
 * @param {{width: number, height: number}} card - the size of the card
 * @param {{width: number, height: number}} view - the size of the window
 * @returns {{left: number, top: number}} the place of the card
 */
export function cardPosition(target, card, view) {
    const inside = (value, size, max) => Math.max(GAP, Math.min(value, max - size - GAP));
    const top = inside(target.top, card.height, view.height);
    const left = inside(target.left, card.width, view.width);
    if (view.width - target.right >= card.width + 2 * GAP) {
        return { left: target.right + GAP, top };
    }
    if (target.left >= card.width + 2 * GAP) {
        return { left: target.left - card.width - GAP, top };
    }
    if (view.height - target.bottom >= card.height + 2 * GAP) {
        return { left, top: target.bottom + GAP };
    }
    if (target.top >= card.height + 2 * GAP) {
        return { left, top: target.top - card.height - GAP };
    }
    return {
        left: inside((view.width - card.width) / 2, card.width, view.width),
        top: inside((view.height - card.height) / 2, card.height, view.height),
    };
}

/**
 * Was the tour already seen or refused in this browser
 * @param {Storage} storage - the storage of the browser
 * @returns {boolean} true also when the storage cannot be used: the tour would come back each time
 */
export function isTourSeen(storage) {
    try {
        return storage.getItem(STORAGE_KEY) !== null;
    } catch {
        return true;
    }
}

/**
 * Do not offer the tour again in this browser
 * @param {Storage} storage - the storage of the browser
 */
export function setTourSeen(storage) {
    try {
        storage.setItem(STORAGE_KEY, '1');
    } catch (error) {
        console.warn(error);
    }
}
