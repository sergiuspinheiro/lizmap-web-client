/**
 * @module components/MapViews.js
 * @name MapViews
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { mainLizmap } from '../modules/Globals.js';
import { mapView, showView } from '../modules/Story.js';
import { html, render } from 'lit-html';

/**
 * Map views saved by the connected user, in the database: the layer tree
 * order and the layers added from the data catalog. A saved view can be
 * loaded again on the same map, and shared with a user or a group when the
 * sharing is enabled: the view then keeps the extent and the layers shown too.
 * @class
 * @name MapViews
 * @augments HTMLElement
 */
export default class MapViews extends HTMLElement {
    constructor() {
        super();
        this._views = [];
        this._selected = '';
        this._busy = false;
        // Views shared with the user, and groups it can share with
        this._shared = [];
        this._groups = [];
        // Recipients of the selected view, null when they are not shown
        this._recipients = null;
        this._target = '';
        this._login = '';
    }

    connectedCallback() {
        this._render();
        this.refresh();
    }

    /**
     * URLs of the map views actions, only given to connected users
     * @type {object|undefined}
     */
    get urls() {
        return globalThis.lizUrls?.mapViews;
    }

    _params(extra = {}) {
        const params = globalThis.lizUrls.params;
        return new URLSearchParams({ repository: params.repository, project: params.project, ...extra });
    }

    async _request(url, extra = {}, post = false) {
        const response = post
            ? await fetch(url, { method: 'POST', body: this._params(extra) })
            : await fetch(url + '?' + this._params(extra).toString());
        if (!response.ok) {
            let message = response.statusText;
            try {
                message = (await response.json()).error || message;
            } catch {
                // Not a JSON response
            }
            const error = new Error(message);
            error.status = response.status;
            throw error;
        }
        return response.json();
    }

    async _run(action) {
        this._busy = true;
        this._render();
        try {
            await action();
        } catch (error) {
            console.error(error);
            const message = error.status === 422
                ? lizDict['mapviews.share.unknown']
                : lizDict['mapviews.error'] + ' (' + error.message + ')';
            lizMap.addMessage(message, 'danger', true);
        }
        this._busy = false;
        this._render();
    }

    /**
     * Reload the list of saved views
     * @returns {Promise<void>}
     */
    refresh() {
        if (!this.urls) {
            return Promise.resolve();
        }
        return this._run(async () => {
            this._views = await this._request(this.urls.list);
            if (this._canShare) {
                const shared = await this._request(this.urls.shared);
                this._shared = shared.views;
                this._groups = shared.groups;
            }
        });
    }

    /**
     * Is the sharing of the views enabled
     * @type {boolean}
     */
    get _canShare() {
        return Boolean(this.urls?.share);
    }

    /**
     * The view chosen, if it was shared by another user
     * @type {object|undefined}
     */
    get _selectedShared() {
        return this._shared.find(view => String(view.id) === this._selected);
    }

    _select(id) {
        this._selected = id;
        this._recipients = null;
        this._render();
    }

    /**
     * Save the current layer order and catalog layers
     * @param {string} name - the view name, an existing view of this name is replaced
     * @returns {Promise<void>}
     */
    save(name) {
        const treeview = document.querySelector('lizmap-treeview');
        const catalog = document.querySelector('lizmap-catalog');
        const config = {
            order: treeview?.arrangement?.order || {},
            catalog: catalog?.addedLayers || [],
            external: catalog?.externalLayers || [],
            imports: catalog?.profileLayers || [],
        };
        if (this._canShare) {
            config.map = mapView(mainLizmap);
        }
        return this._run(async () => {
            const view = await this._request(this.urls.save, { name, config: JSON.stringify(config) }, true);
            this._views = await this._request(this.urls.list);
            this._selected = String(view.id);
            this._recipients = null;
            lizMap.addMessage(lizDict['mapviews.saved'], 'info', true);
        });
    }

    /**
     * Load a saved view
     * @param {string} id - the view id
     * @returns {Promise<void>}
     */
    load(id) {
        return this._run(async () => {
            const view = await this._request(this.urls.get, { id });
            const treeview = document.querySelector('lizmap-treeview');
            treeview?.arrangement?.setOrder(view.config?.order, mainLizmap.state.layerTree, mainLizmap.map);
            const wanted = view.config?.catalog || [];
            const added = await document.querySelector('lizmap-catalog')?.restore(wanted) ?? 0;
            await document.querySelector('lizmap-catalog')?.restoreExternal(view.config?.external || []);
            await document.querySelector('lizmap-catalog')?.restoreProfile(view.config?.imports || []);
            if (this._canShare) {
                showView(mainLizmap, view.config?.map);
            }
            treeview?.refresh();
            const missing = wanted.length - added + (view.removed || 0);
            if (this._selectedShared && missing > 0) {
                lizMap.addMessage(lizDict['mapviews.missing'].replace('%s', missing), 'info', true);
            }
        });
    }

    /**
     * Delete a saved view
     * @param {string} id - the view id
     * @returns {Promise<void>}
     */
    delete(id) {
        return this._run(async () => {
            await this._request(this.urls.delete, { id }, true);
            this._views = await this._request(this.urls.list);
            this._selected = '';
            this._recipients = null;
        });
    }

    _confirmDelete() {
        const name = this._views.find(view => String(view.id) === this._selected)?.name ?? '';
        if (confirm(lizDict['mapviews.delete.confirm'].replace('%s', () => name))) {
            this.delete(this._selected);
        }
    }

    /**
     * A view of the same name is replaced: ask before
     * @param {string} name - the view name
     * @returns {boolean} true to save
     */
    _confirmReplace(name) {
        return !this._views.some(view => view.name === name)
            || confirm(lizDict['mapviews.replace.confirm'].replace('%s', () => name));
    }

    /**
     * Show or hide the recipients of the selected view
     * @returns {Promise<void>}
     */
    toggleRecipients() {
        if (this._recipients) {
            this._recipients = null;
            this._render();
            return Promise.resolve();
        }
        return this._run(async () => {
            this._recipients = await this._request(this.urls.recipients, { id: this._selected });
        });
    }

    /**
     * Share the selected view
     * @param {string} type - user or group
     * @param {string} target - the login or the identifier of the group
     * @returns {Promise<void>}
     */
    share(type, target) {
        return this._run(async () => {
            this._recipients = await this._request(this.urls.share, { id: this._selected, type, target }, true);
            this._login = '';
        });
    }

    /**
     * Stop sharing the selected view
     * @param {string} type - user or group
     * @param {string} target - the login or the identifier of the group
     * @returns {Promise<void>}
     */
    unshare(type, target) {
        return this._run(async () => {
            this._recipients = await this._request(this.urls.unshare, { id: this._selected, type, target }, true);
        });
    }

    /**
     * Remove a view shared by another user from the list of the current one
     * @param {string} id - the view id
     * @returns {Promise<void>}
     */
    leave(id) {
        return this._run(async () => {
            await this._request(this.urls.unshare, { id, type: 'user', target: this.urls.login }, true);
            this._shared = (await this._request(this.urls.shared)).views;
            // It may still be shared with a group
            this._selected = this._selectedShared ? id : '';
        });
    }

    _recipientsTemplate() {
        if (!this._recipients) {
            return '';
        }
        const group = this._target.startsWith('group:') ? this._target.substring(6) : null;
        return html`
            <div class="mapviews-recipients">
                <b>${lizDict['mapviews.share.title']}</b>
                ${this._recipients.length ? html`<ul>${this._recipients.map(({ type, target, label }) => {
                    const name = type === 'group' ? lizDict['mapviews.share.group'].replace('%s', label) : label;
                    const title = lizDict['mapviews.share.remove'].replace('%s', label);
                    return html`<li><span>${name}</span>
                        <button type="button" class="btn btn-sm" title=${title} aria-label=${title} ?disabled=${this._busy}
                            @click=${() => this.unshare(type, target)}><i class="icon-remove"></i></button></li>`;
                })}</ul>` : html`<p>${lizDict['mapviews.share.none']}</p>`}
                <form @submit=${(e) => {
                    e.preventDefault();
                    if (group !== null) {
                        this.share('group', group);
                    } else if (this._login.trim()) {
                        this.share('user', this._login.trim());
                    }
                }}>
                    <select class="form-select form-select-sm" aria-label="${lizDict['mapviews.share.with']}"
                        @change=${(e) => { this._target = e.target.value; this._render(); }}>
                        <option value="">${lizDict['mapviews.share.user']}</option>
                        ${this._groups.map(item => html`<option value="group:${item.id}">${
                            lizDict['mapviews.share.group'].replace('%s', item.name)}</option>`)}
                    </select>
                    ${group === null ? html`<input type="text" class="form-control form-control-sm" maxlength="100" required autocomplete="off"
                        placeholder="${lizDict['mapviews.share.login']}" aria-label="${lizDict['mapviews.share.login']}"
                        .value=${this._login} @input=${(e) => { this._login = e.target.value; }}>` : ''}
                    <button type="submit" class="btn btn-sm btn-primary" ?disabled=${this._busy}>${lizDict['mapviews.share']}</button>
                </form>
                <p class="mapviews-help">${lizDict['mapviews.share.help']}</p>
            </div>`;
    }

    _deleteTemplate() {
        const shared = this._selectedShared;
        if (shared) {
            // A view shared with a group stays in the list of its members
            return shared.direct ? html`<button type="button" class="btn btn-sm mapviews-leave" ?disabled=${this._busy}
                title="${lizDict['mapviews.leave']}" aria-label="${lizDict['mapviews.leave']}"
                @click=${() => this.leave(this._selected)}><i class="icon-remove"></i></button>` : '';
        }
        return html`
            ${this._canShare ? html`<button type="button" class="btn btn-sm mapviews-share" ?disabled=${this._busy || !this._selected}
                title="${lizDict['mapviews.share']}" aria-label="${lizDict['mapviews.share']}" aria-expanded="${this._recipients !== null}"
                @click=${() => this.toggleRecipients()}><i class="icon-share"></i></button>` : ''}
            <button type="button" class="btn btn-sm mapviews-delete" ?disabled=${this._busy || !this._selected}
                title="${lizDict['mapviews.delete']}" aria-label="${lizDict['mapviews.delete']}"
                @click=${() => this._confirmDelete()}><i class="icon-trash"></i></button>`;
    }

    _optionTemplate(view, label) {
        return html`<option value="${view.id}" ?selected=${this._selected === String(view.id)}>${label}</option>`;
    }

    _render() {
        if (!this.urls) {
            render(html`<p class="mapviews-login">${lizDict['mapviews.login']}</p>`, this);
            return;
        }
        render(html`
            <div class="mapviews-load">
                <select class="mapviews-list form-select form-select-sm" ?disabled=${this._busy}
                    @change=${(e) => this._select(e.target.value)}>
                    <option value="" ?selected=${this._selected === ''}>${lizDict['mapviews.choose']}</option>
                    ${this._shared.length ? html`
                        <optgroup label="${lizDict['mapviews.mine']}">${this._views.map(view => this._optionTemplate(view, view.name))}</optgroup>
                        <optgroup label="${lizDict['mapviews.shared']}">${this._shared.map(view => this._optionTemplate(view,
                            lizDict['mapviews.shared.by'].replace(/%[nu]/g, key => key === '%n' ? view.name : view.owner)))}</optgroup>`
                        : this._views.map(view => this._optionTemplate(view, view.name))}
                </select>
                <button type="button" class="btn btn-sm mapviews-apply" ?disabled=${this._busy || !this._selected}
                    @click=${() => this.load(this._selected)}>${lizDict['mapviews.load']}</button>
                ${this._deleteTemplate()}
            </div>
            ${this._recipientsTemplate()}
            <form class="mapviews-save" @submit=${(e) => {
                e.preventDefault();
                const input = e.target.querySelector('input');
                const name = input.value.trim();
                if (name && this._confirmReplace(name)) {
                    this.save(name);
                }
            }}>
                <input type="text" class="form-control form-control-sm mapviews-name" maxlength="100" required
                    placeholder="${lizDict['mapviews.name']}"
                    .value=${this._views.find(v => String(v.id) === this._selected)?.name || ''}>
                <button type="submit" class="btn btn-sm btn-primary mapviews-submit"
                    ?disabled=${this._busy}>${lizDict['mapviews.save']}</button>
            </form>
        `, this);
    }
}
