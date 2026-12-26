import { expect } from 'chai';

import { availableSteps, cardPosition, isTourSeen, setTourSeen, TOUR_STEPS } from 'assets/src/modules/GuidedTour.js';

describe('GuidedTour', function () {
    it('Steps: only the ones with a visible target', function () {
        const visible = ['#button-switcher', '#menuToggle', '#newOlMap'];
        const steps = availableSteps(TOUR_STEPS, selector => visible.includes(selector) ? selector : null);
        expect(steps).to.be.deep.eq([
            { id: 'layers', target: '#button-switcher' },
            { id: 'map', target: '#newOlMap' },
            { id: 'tools', target: '#menuToggle' },
            { id: 'help', target: '#menuToggle' },
        ]);
        expect(availableSteps(TOUR_STEPS, () => null)).to.be.deep.eq([]);
    });

    it('Position of the card', function () {
        const card = { width: 300, height: 150 };
        const view = { width: 1000, height: 600 };
        const box = (left, top, right, bottom) => ({ left, top, right, bottom });
        // On the right, on the left, under and over the target
        expect(cardPosition(box(0, 100, 50, 500), card, view)).to.be.deep.eq({ left: 62, top: 100 });
        expect(cardPosition(box(900, 0, 1000, 50), card, view)).to.be.deep.eq({ left: 588, top: 12 });
        expect(cardPosition(box(0, 0, 1000, 50), card, view)).to.be.deep.eq({ left: 12, top: 62 });
        expect(cardPosition(box(0, 500, 1000, 600), card, view)).to.be.deep.eq({ left: 12, top: 338 });
        // The target fills the window: in its middle
        expect(cardPosition(box(0, 0, 1000, 600), card, view)).to.be.deep.eq({ left: 350, top: 225 });
        // Never out of the window
        expect(cardPosition(box(0, 580, 50, 600), card, view)).to.be.deep.eq({ left: 62, top: 438 });
        expect(cardPosition(box(0, 0, 200, 400), card, { width: 310, height: 160 })).to.be.deep.eq({ left: 12, top: 12 });
    });

    it('Seen once', function () {
        const values = {};
        const storage = { getItem: key => values[key] ?? null, setItem: (key, value) => { values[key] = value; } };
        expect(isTourSeen(storage)).to.be.eq(false);
        setTourSeen(storage);
        expect(isTourSeen(storage)).to.be.eq(true);
        // Without storage, the tour is not offered at each visit
        const blocked = { getItem: () => { throw new Error('blocked'); } };
        expect(isTourSeen(blocked)).to.be.eq(true);
    });
});
