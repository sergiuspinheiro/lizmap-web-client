/**
 * @module modules/LocationPlan.js
 * @name LocationPlan
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

/** An error of the server, with its reason and the sheet being printed */
export class LocationPlanError extends Error {
    /**
     * The error
     * @param {string} message - the message of the server, for the console
     * @param {string} reason - geometry, large, limit, sheet, expired or an empty string
     */
    constructor(message, reason) {
        super(message);
        this.name = 'LocationPlanError';
        this.reason = reason;
    }
}

/**
 * Send a request of a location plan
 * @param {string} url - the address, with the repository and the project
 * @param {object} params - the other parameters
 * @returns {Promise<Response>} the answer
 */
async function post(url, params) {
    const response = await fetch(url, { method: 'POST', body: new URLSearchParams(params) });
    if (!response.ok) {
        const data = await response.json().catch(() => ({}));
        throw new LocationPlanError(data.error || `HTTP ${response.status}`, data.reason || '');
    }
    return response;
}

/**
 * The document of a location plan, made step by step on the server: what
 * applies to the parcel, each sheet, then the document. A step in error can be
 * tried again, without a new number.
 * @class
 */
export class LocationPlanDocument {
    /**
     * A document not started yet
     * @param {{start: string, sheet: string, document: string}} urls - the addresses of the steps
     * @param {{geometry: string, applicant: string, purpose: string}} params - what the user gave
     */
    constructor(urls, params) {
        this._urls = urls;
        this._params = params;
        this._printed = 0;
        /** @type {object|null} the answer of the first step: id, number, geometry, sheets and layers */
        this.plan = null;
        /** @type {{blob: object, name: string}|null} the document, when it is ready */
        this.file = null;
    }

    /**
     * Do the steps not done yet
     * @param {(step: string, index?: number) => void} onProgress - called before each step, with its name (checking, printing or joining)
     *                                and, for a sheet, its index
     * @returns {Promise<void>}
     */
    async make(onProgress) {
        if (!this.plan) {
            onProgress('checking');
            this.plan = await (await post(this._urls.start, this._params)).json();
        }
        const id = this.plan.id;
        while (this._printed < this.plan.sheets.length) {
            onProgress('printing', this._printed);
            await post(this._urls.sheet, { id, sheet: String(this._printed) });
            this._printed++;
        }
        if (!this.file) {
            onProgress('joining');
            const response = await post(this._urls.document, { id });
            this.file = {
                blob: await response.blob(),
                name: `planta-localizacao-${this.plan.number.replace('/', '-')}.pdf`,
            };
        }
    }

    /**
     * The title of the sheet being printed
     * @returns {string} the title, empty when no sheet is being printed
     */
    get currentSheet() {
        return this.plan?.sheets[this._printed]?.title || '';
    }

    /**
     * The sheets whose scale is not the usual one, because the parcel did not fit
     * @returns {string} e.g. "Planta de ordenamento 1:10000"
     */
    get changedScales() {
        return (this.plan?.sheets || []).filter(sheet => !sheet.fixed)
            .map(sheet => `${sheet.title} 1:${sheet.scale}`).join(', ');
    }

    /**
     * The layers of a status
     * @param {string} status - applies, absent or unchecked
     * @returns {Array<{title: string, percent: number|null}>} the layers
     */
    layers(status) {
        return (this.plan?.layers || []).filter(layer => layer.status === status);
    }
}
