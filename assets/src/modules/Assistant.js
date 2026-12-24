/**
 * @module modules/Assistant.js
 * @name Assistant
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { html } from 'lit-html';

/**
 * POST a form to the assistant
 * @param {string} url - the action URL
 * @param {object} params - the form parameters
 * @returns {Promise<object>} the JSON answer
 * @throws {Error} with the `reason` of the error, to explain it to the user
 */
export async function postAssistant(url, params) {
    const response = await fetch(url, {
        method: 'POST',
        body: new URLSearchParams(params),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const error = new Error(data.error || response.statusText);
        // A gateway timeout comes from the web server, without JSON
        error.reason = data.reason || ({ 504: 'timeout', 429: 'busy', 401: 'login' })[response.status] || 'error';
        throw error;
    }
    return data;
}

/**
 * An assistant error, in simple words, with the technical message aside
 * @param {{reason: string, message: string}} error - the error
 * @param {object} dict - the translations
 * @returns {import('lit-html').TemplateResult} the template
 */
export function assistantErrorTemplate(error, dict) {
    const text = dict['catalog.ai.error.' + error.reason] || dict['catalog.ai.error'];
    return html`
        <div class="catalog-error catalog-ai-error">
            <p>${text}</p>
            ${error.message ? html`<details><summary>${dict['catalog.ai.error.details']}</summary>
                <code>${error.message}</code></details>` : ''}
        </div>`;
}
