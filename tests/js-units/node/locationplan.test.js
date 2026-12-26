import { expect } from 'chai';

import { LocationPlanDocument, LocationPlanError } from 'assets/src/modules/LocationPlan.js';

const urls = { start: '/start', sheet: '/sheet', document: '/document' };
const plan = {
    id: 'abc',
    number: '2026/00012',
    sheets: [{ title: 'Ordenamento', scale: 5000, fixed: true }, { title: 'Condicionantes', scale: 10000, fixed: false }],
    layers: [
        { title: 'RAN', status: 'applies', percent: 12.5 },
        { title: 'REN', status: 'absent', percent: null },
        { title: 'POC', status: 'unchecked', percent: null },
    ],
};

describe('Location plan', function () {
    let currentFetch;
    let requests;
    let answer;

    beforeEach(function () {
        // Not before the tests: the global setup changes it
        currentFetch = globalThis.fetch;
        requests = [];
        answer = () => null;
        globalThis.fetch = async (url, options) => {
            const params = Object.fromEntries(options.body);
            requests.push([url, params, options.method]);
            return answer(url, params) || new Response(url === '/start' ? JSON.stringify(plan) : 'pdf');
        };
    });

    afterEach(function () {
        globalThis.fetch = currentFetch;
    });

    it('Steps', async function () {
        const steps = [];
        const doc = new LocationPlanDocument(urls, { geometry: '{}', applicant: 'Ana', purpose: '' });
        expect(doc.currentSheet).to.be.eq('');
        expect(doc.layers('applies')).to.deep.eq([]);
        await doc.make((step, index) => steps.push([step, index, doc.currentSheet]));
        expect(steps).to.deep.eq([
            ['checking', undefined, ''],
            ['printing', 0, 'Ordenamento'],
            ['printing', 1, 'Condicionantes'],
            ['joining', undefined, ''],
        ]);
        expect(requests).to.deep.eq([
            ['/start', { geometry: '{}', applicant: 'Ana', purpose: '' }, 'POST'],
            ['/sheet', { id: 'abc', sheet: '0' }, 'POST'],
            ['/sheet', { id: 'abc', sheet: '1' }, 'POST'],
            ['/document', { id: 'abc' }, 'POST'],
        ]);
        expect(doc.file.name).to.be.eq('planta-localizacao-2026-00012.pdf');
        expect(await doc.file.blob.text()).to.be.eq('pdf');
        expect(doc.changedScales).to.be.eq('Condicionantes 1:10000');
        expect(doc.layers('unchecked').map(layer => layer.title)).to.deep.eq(['POC']);
    });

    it('Goes on after an error, with the same number', async function () {
        let fails = true;
        answer = (url, params) => fails && params.sheet === '1'
            ? new Response('{"error":"The sheet cannot be printed","reason":"sheet"}', { status: 502 }) : null;
        const doc = new LocationPlanDocument(urls, {});
        const error = await doc.make(() => {}).catch(e => e);
        expect(error).to.be.instanceOf(LocationPlanError);
        expect(error.reason).to.be.eq('sheet');
        expect(doc.currentSheet).to.be.eq('Condicionantes');
        expect(doc.file).to.be.eq(null);

        fails = false;
        requests = [];
        await doc.make(() => {});
        expect(requests.map(request => request[0])).to.deep.eq(['/sheet', '/document']);
        expect(doc.file).to.not.be.eq(null);
    });

    it('Error which is not JSON', async function () {
        answer = () => new Response('<html>', { status: 504 });
        const error = await new LocationPlanDocument(urls, {}).make(() => {}).catch(e => e);
        expect(error.message).to.be.eq('HTTP 504');
        expect(error.reason).to.be.eq('');
    });
});
