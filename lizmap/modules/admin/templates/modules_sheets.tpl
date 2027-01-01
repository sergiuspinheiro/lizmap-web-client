{* The sheets of the location plans of the map chosen in modules_layers.tpl, and a plan to try them *}
<div id="module-sheets" class="module-layers-kind" data-options="{$sheetsJson|eschtml}" hidden>
  <div class="fw-bold">{@admin~modules.sheets.title@}</div>
  <p class="form-text">{@admin~modules.sheets.help@}</p>
  <ol class="module-sheets-list"></ol>
  <p class="module-sheets-message text-danger" role="status"></p>
  <p>{@admin~modules.sheets.models@}
    <a href="{$modelsUrl|eschtml}planta-localizacao.qpt" download>{@admin~modules.sheets.model.location@}</a>,
    <a href="{$modelsUrl|eschtml}planta-ordenamento.qpt" download>{@admin~modules.sheets.model.zoning@}</a>,
    <a href="{$modelsUrl|eschtml}planta-condicionantes.qpt" download>{@admin~modules.sheets.model.constraints@}</a></p>
  <div class="module-layers-try">
    <button type="button" class="btn btn-outline-secondary" data-action="test">{@admin~modules.sheets.test@}</button>
    <span class="form-text" role="status">{@admin~modules.sheets.test.help@}</span>
  </div>
</div>
<script>
{literal}
document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('module-sheets');
    const options = JSON.parse(root.dataset.options);
    const {texts, urls} = options;
    const list = root.querySelector('.module-sheets-list');
    const message = root.querySelector('.module-sheets-message');
    const button = root.querySelector('[data-action="test"]');
    const status = button.nextElementSibling;
    const form = root.closest('form');
    const create = (tag, className = '', text = '') => {
        const element = document.createElement(tag);
        element.className = className;
        element.textContent = text;
        return element;
    };
    let settings = null;
    let sheets = [];
    let automatic = '';

    const encode = items => items.map(item => encodeURIComponent(item.layout) + '=' + encodeURIComponent(item.title.trim())).join('&');
    const save = () => {
        const used = sheets.filter(sheet => sheet.used);
        const value = encode(used);
        // As without choice: a new layout with the prefix is then a sheet too
        settings.set(value === automatic ? '' : value);
        message.textContent = used.length > options.max ? texts.max : used.length === 0 ? texts.empty : '';
        button.disabled = used.length === 0;
    };
    const details = sheet => {
        if (sheet.reason) {
            return texts['reason.' + sheet.reason];
        }
        const missing = options.labels.filter(label => !sheet.labels.includes(label));
        return [
            texts.scale.replace('{scale}', sheet.scale.toLocaleString()),
            sheet.theme ? texts.theme.replace('{theme}', () => sheet.theme) : texts[sheet.theme === '' ? 'locked' : 'notheme'],
            missing.length ? texts.missing.replace('{labels}', missing.join(', ')) : texts.complete,
        ].join(' · ');
    };
    const draw = () => {
        list.replaceChildren(...sheets.map((sheet, index) => {
            const item = create('li', 'module-sheets-item');
            const label = create('label');
            const box = create('input', 'form-check-input');
            box.type = 'checkbox';
            box.checked = sheet.used;
            box.disabled = sheet.reason !== '';
            label.append(box, ' ', sheet.layout);
            box.addEventListener('change', () => {
                sheet.used = box.checked;
                // The sheets first, in their order
                sheets = [...sheets.filter(other => other.used), ...sheets.filter(other => !other.used)];
                draw();
                save();
            });
            item.append(label);
            if (sheet.used) {
                const row = create('div', 'module-layers-try');
                const title = create('input', 'form-control form-control-sm');
                title.type = 'text';
                title.maxLength = 100;
                title.value = sheet.title;
                title.setAttribute('aria-label', texts.sheetTitle + ': ' + sheet.layout);
                title.addEventListener('input', () => {
                    sheet.title = title.value;
                    save();
                });
                row.append(title);
                for (const [text, step] of [['up', -1], ['down', 1]]) {
                    const move = create('button', 'btn btn-sm btn-outline-secondary', step < 0 ? '↑' : '↓');
                    move.type = 'button';
                    move.title = texts[text];
                    move.setAttribute('aria-label', texts[text] + ': ' + sheet.layout);
                    move.disabled = !sheets[index + step]?.used;
                    move.addEventListener('click', () => {
                        [sheets[index], sheets[index + step]] = [sheets[index + step], sheets[index]];
                        draw();
                        save();
                    });
                    row.append(move);
                }
                item.append(row);
            }
            item.append(create('div', 'form-text' + (!sheet.reason && sheet.theme === null ? ' text-danger' : ''), details(sheet)));
            return item;
        }));
    };
    const read = async sheetsChosen => {
        const response = await fetch(urls.sheets + (urls.sheets.includes('?') ? '&' : '?') + new URLSearchParams({map: settings.map, sheets: sheetsChosen}));
        if (!response.ok) {
            throw new Error(response.status);
        }
        return response.json();
    };

    document.getElementById('module-layers').addEventListener('mapchange', async event => {
        root.hidden = false;
        settings = event.detail;
        const mine = settings;
        list.replaceChildren();
        message.textContent = '';
        button.disabled = true;
        try {
            const usual = await read('');
            const found = settings.value === '' ? usual : await read(settings.value);
            if (mine !== settings) {
                return;
            }
            automatic = encode(usual.filter(sheet => sheet.used));
            sheets = found;
            draw();
            const used = sheets.some(sheet => sheet.used);
            button.disabled = !used;
            message.textContent = sheets.length === 0 ? texts.nolayout : used ? '' : texts.empty;
        } catch {
            message.textContent = texts.failed;
        }
    });

    // The same steps as in the map, with what is chosen in the page, saved or not
    button.addEventListener('click', async () => {
        const [repository, project] = settings.map.split(/\/(.*)/);
        const post = async (url, params) => {
            const response = await fetch(url, {method: 'POST', body: new URLSearchParams({repository, project, test: '1', ...params})});
            if (!response.ok) {
                throw new Error((await response.json().catch(() => ({}))).reason || '');
            }
            return response;
        };
        const value = name => form.querySelector('[name="' + name + '"]').value;
        button.disabled = true;
        status.className = 'form-text';
        status.textContent = texts.testing;
        try {
            const plan = await (await post(urls.start, {
                sheets: encode(sheets.filter(sheet => sheet.used)),
                parcels: document.getElementById('module-layers-planParcels')?.value || '',
                organisation: value('locationPlanOrganisation'),
                notice: value('locationPlanNotice'),
                applicant: texts.testApplicant,
                purpose: texts.testPurpose,
            })).json();
            for (const [index, sheet] of plan.sheets.entries()) {
                status.textContent = texts.printing.replace('{sheet}', () => sheet.title);
                await post(urls.sheet, {id: plan.id, sheet: String(index)});
            }
            const file = await (await post(urls.document, {id: plan.id})).blob();
            const link = create('a', '', texts.testDone);
            link.href = URL.createObjectURL(file);
            link.download = 'planta-teste.pdf';
            status.replaceChildren(link);
            link.click();
        } catch (error) {
            status.className = 'text-danger';
            status.textContent = texts['testFailed.' + error.message] || texts.testFailed;
        }
        button.disabled = false;
    });
});
{/literal}
</script>
