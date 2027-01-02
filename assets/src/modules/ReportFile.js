/**
 * @module modules/ReportFile.js
 * @name ReportFile
 * @copyright 2027 3Liz
 * @license MPL-2.0
 */

import { strToU8, zipSync } from 'fflate';

/**
 * A text document, written by this module in DOCX or in ODT.
 * @typedef {object} Report
 * @property {string} title - The title
 * @property {string} lang - The language, as pt-PT
 * @property {string} page - The text before the page number
 * @property {Array<object>} blocks - The content, one of:
 * - {type: 'title'|'heading'|'text'|'small', text}
 * - {type: 'list', items: string[]}
 * - {type: 'image', data: Uint8Array, width, height, maxHeight, alt}, a PNG with its size in pixels
 * - {type: 'table', columns: Array<{title, width, right}>, rows: Array<Array<string|{bar: number, color: string}>>}, the widths being parts
 *   of the page, and a bar going from 0 to 1 with a color as #rrggbb
 */

/** Width of the text in an A4 page, in centimeters, and its margins */
const TEXT_WIDTH = 17;
const MARGIN = 2;
/** Height of an image, for its heading to stay in the same page */
const MAX_HEIGHT = 20;
const BAR_HEIGHT = 0.22;
/** The cells have a space on both sides */
const CELL_SPACE = 0.2;
/** A table of this number of rows at most is not cut between two pages */
const WHOLE_ROWS = 15;
const TITLE_COLOR = '2f5266';
const LINE_COLOR = 'd5dde2';
const HEADER_COLOR = 'eef3f6';
const SMALL_COLOR = '555555';

const EMU = 360000;
const TWIPS = 567;

/**
 * Write a text in XML, without the characters XML refuses
 * @param {string} text - The text
 * @returns {string} The XML
 */
function escape(text) {
    // eslint-disable-next-line no-control-regex
    return String(text).replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f\ufffe\uffff]/g, '')
        .replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;');
}

/**
 * The size of an image in the page
 * @param {{width: number, height: number, maxWidth: ?number, maxHeight: ?number}} image - Its size in pixels, and its limits in centimeters
 * @returns {{width: number, height: number}} The size in centimeters
 */
export function imageSize({ width, height, maxWidth = TEXT_WIDTH, maxHeight = MAX_HEIGHT }) {
    const ratio = Math.min(maxWidth / width, maxHeight / height);
    return { width: width * ratio, height: height * ratio };
}

/**
 * The width of a bar, which is seen even for a small value
 * @param {number} part - The part of the longest bar, from 0 to 1
 * @param {number} column - The width of the column, as a part of the page
 * @returns {number} The width in centimeters
 */
function barWidth(part, column) {
    return Math.max(0.05, part * (column * TEXT_WIDTH - 2 * CELL_SPACE));
}

/**
 * A PNG of one color, for the bars
 * @param {string} color - The color, as #rrggbb
 * @returns {Uint8Array} The file
 */
function colorPng(color) {
    const crcTable = Array.from({ length: 256 }, (_, index) => {
        let value = index;
        for (let bit = 0; bit < 8; bit++) {
            value = value & 1 ? 0xedb88320 ^ value >>> 1 : value >>> 1;
        }
        return value;
    });
    const number = value => [24, 16, 8, 0].map(shift => value >>> shift & 255);
    const chunk = (name, content) => {
        const bytes = [...strToU8(name), ...content];
        const crc = bytes.reduce((value, byte) => crcTable[(value ^ byte) & 255] ^ value >>> 8, -1) ^ -1;
        return [...number(content.length), ...bytes, ...number(crc)];
    };
    // One line of one pixel, in a zlib stream without compression
    const line = [0, ...[1, 3, 5].map(index => parseInt(color.slice(index, index + 2), 16))];
    let [a, b] = [1, 0];
    for (const byte of line) {
        a += byte;
        b += a;
    }
    return new Uint8Array([
        137, 80, 78, 71, 13, 10, 26, 10,
        ...chunk('IHDR', [...number(1), ...number(1), 8, 2, 0, 0, 0]),
        ...chunk('IDAT', [0x78, 0x01, 1, line.length, 0, 255 - line.length, 255, ...line, b >> 8, b & 255, a >> 8, a & 255]),
        ...chunk('IEND', []),
    ]);
}

/**
 * The files of the images of a report, with the one of each color of the bars
 * @param {Report} report - The report
 * @returns {Map<object|string, {name: string, data: Uint8Array}>} The files by block, and the ones of the bars by color
 */
function imageFiles(report) {
    const files = new Map();
    for (const { bar, color } of report.blocks.flatMap(({ rows }) => rows ?? []).flat()) {
        if (bar !== undefined && !files.has(color)) {
            files.set(color, { name: `bar${files.size}.png`, data: colorPng(color) });
        }
    }
    for (const block of report.blocks.filter(({ type }) => type === 'image')) {
        files.set(block, { name: `image${files.size}.png`, data: block.data });
    }
    return files;
}

/**
 * Is a block just before a table, as a chart with its values
 * @param {Report} report - The report
 * @param {number} index - The position of the block
 * @returns {boolean} The answer
 */
function beforeTable(report, index) {
    return report.blocks[index + 1]?.type === 'table';
}

/**
 * Make the archive of a document
 * @param {{[name: string]: string|Uint8Array}} files - The files: the texts in XML, and the images
 * @returns {Uint8Array} The archive
 */
function zip(files) {
    return zipSync(Object.fromEntries(Object.entries(files).map(([name, content]) => typeof content === 'string'
        // The type of an ODT is the first file, and it is not compressed
        ? [name, [strToU8(content), { level: name === 'mimetype' ? 0 : 6 }]]
        : [name, [content, { level: 0 }]])));
}

const XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n';

/**
 * Write a report in DOCX
 * @param {Report} report - The report
 * @returns {Uint8Array} The file
 */
export function toDocx(report) {
    const images = imageFiles(report);
    const ids = new Map(Array.from(images.keys(), (key, index) => [key, `rIdImage${index}`]));
    let drawings = 0;
    const drawing = (key, width, height, alt) => {
        const id = ++drawings;
        const extent = `cx="${Math.round(width * EMU)}" cy="${Math.round(height * EMU)}"`;
        return `<w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent ${extent}/>`
            + `<wp:docPr id="${id}" name="Image ${id}" descr="${escape(alt)}"/>`
            + '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic>'
            + `<pic:nvPicPr><pic:cNvPr id="${id}" name="${images.get(key).name}"/><pic:cNvPicPr/></pic:nvPicPr>`
            + `<pic:blipFill><a:blip r:embed="${ids.get(key)}"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>`
            + `<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext ${extent}/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>`
            + '</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r>';
    };
    const run = text => `<w:r><w:t xml:space="preserve">${escape(text)}</w:t></w:r>`;
    const paragraph = (style, content, more = '') => `<w:p><w:pPr><w:pStyle w:val="${style}"/>${more}</w:pPr>${content}</w:p>`;
    const table = ({ columns, rows }) => {
        const widths = columns.map(({ width }) => Math.round(width * TEXT_WIDTH * TWIPS));
        const cell = (content, index, header, together) => {
            const bar = content?.bar !== undefined;
            const rules = `${together ? '<w:keepNext/>' : ''}${columns[index].right ? '<w:jc w:val="right"/>' : ''}${bar ? '<w:textAlignment w:val="center"/>' : ''}`;
            const inside = !bar ? run(content) : drawing(content.color, barWidth(content.bar, columns[index].width), BAR_HEIGHT, '');
            return `<w:tc><w:tcPr><w:tcW w:w="${widths[index]}" w:type="dxa"/>${header ? `<w:shd w:val="clear" w:color="auto" w:fill="${HEADER_COLOR}"/>` : ''}`
                + `<w:vAlign w:val="center"/></w:tcPr>${paragraph(header ? 'TableHeading' : 'TableText', inside, rules)}</w:tc>`;
        };
        const row = (cells, header, together) => `<w:tr><w:trPr><w:cantSplit/>${header ? '<w:tblHeader/>' : ''}</w:trPr>`
            + `${cells.map((content, index) => cell(content, index, header, together)).join('')}</w:tr>`;
        const whole = rows.length <= WHOLE_ROWS;
        return `<w:tbl><w:tblPr><w:tblW w:w="${widths.reduce((sum, width) => sum + width, 0)}" w:type="dxa"/>`
            + `<w:tblBorders><w:bottom w:val="single" w:sz="4" w:space="0" w:color="${LINE_COLOR}"/>`
            + `<w:insideH w:val="single" w:sz="4" w:space="0" w:color="${LINE_COLOR}"/></w:tblBorders><w:tblLayout w:type="fixed"/></w:tblPr>`
            + `<w:tblGrid>${widths.map(width => `<w:gridCol w:w="${width}"/>`).join('')}</w:tblGrid>`
            + (columns.some(({ title }) => title) ? row(columns.map(({ title }) => title ?? ''), true, true) : '')
            + `${rows.map((cells, index) => row(cells, false, whole && index < rows.length - 1)).join('')}</w:tbl>${paragraph('TableText', '')}`;
    };
    const styles = { title: 'Title', heading: 'Heading1', text: 'Normal', small: 'Small' };
    const body = report.blocks.map((block, index) => {
        if (block.type === 'table') {
            return table(block);
        }
        if (block.type === 'list') {
            return block.items.map(item => paragraph('ListBullet', run(item))).join('');
        }
        if (block.type === 'image') {
            const { width, height } = imageSize(block);
            return paragraph('Normal', drawing(block, width, height, block.alt), beforeTable(report, index) ? '<w:keepNext/>' : '');
        }
        return paragraph(styles[block.type], run(block.text));
    }).join('');

    const namespaces = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
        + ' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
        + ' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"';
    const style = (id, name, paragraphRules, runRules, base = 'Normal') => `<w:style w:type="paragraph" ${id === 'Normal' ? 'w:default="1" ' : ''}w:styleId="${id}"><w:name w:val="${name}"/>`
        + `${id === 'Normal' ? '' : `<w:basedOn w:val="${base}"/>`}<w:qFormat/><w:pPr>${paragraphRules}</w:pPr><w:rPr>${runRules}</w:rPr></w:style>`;
    const field = name => `<w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText xml:space="preserve"> ${name} </w:instrText></w:r>`
        + '<w:r><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:t>1</w:t></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r>';
    const office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    const word = 'application/vnd.openxmlformats-officedocument.wordprocessingml';
    const margin = MARGIN * TWIPS;

    return zip({
        '[Content_Types].xml': `${XML}<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">`
            + '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            + '<Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/>'
            + `<Override PartName="/word/document.xml" ContentType="${word}.document.main+xml"/>`
            + ['styles', 'numbering', 'footer'].map(name => `<Override PartName="/word/${name}.xml" ContentType="${word}.${name}+xml"/>`).join('')
            + '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>',
        '_rels/.rels': `${XML}<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">`
            + `<Relationship Id="rId1" Type="${office}/officeDocument" Target="word/document.xml"/>`
            + '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>',
        'docProps/core.xml': `${XML}<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"`
            + ` xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>${escape(report.title)}</dc:title><dc:language>${escape(report.lang)}</dc:language></cp:coreProperties>`,
        'word/document.xml': `${XML}<w:document ${namespaces}><w:body>${body}<w:sectPr><w:footerReference w:type="default" r:id="rIdFooter"/>`
            + `<w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="${margin}" w:right="${margin}" w:bottom="${margin}" w:left="${margin}" w:header="567" w:footer="567" w:gutter="0"/>`
            + '</w:sectPr></w:body></w:document>',
        'word/_rels/document.xml.rels': `${XML}<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">`
            + ['styles', 'numbering', 'footer'].map(name => `<Relationship Id="rId${name[0].toUpperCase()}${name.slice(1)}" Type="${office}/${name}" Target="${name}.xml"/>`).join('')
            + `${Array.from(images, ([key, { name }]) => `<Relationship Id="${ids.get(key)}" Type="${office}/image" Target="media/${name}"/>`).join('')}</Relationships>`,
        'word/styles.xml': `${XML}<w:styles ${namespaces}><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:sz w:val="20"/>`
            + `<w:lang w:val="${escape(report.lang)}"/></w:rPr></w:rPrDefault></w:docDefaults>`
            + style('Normal', 'Normal', '<w:spacing w:after="120"/>', '')
            + style('Title', 'Title', '<w:spacing w:after="80"/>', `<w:color w:val="${TITLE_COLOR}"/><w:sz w:val="44"/>`)
            + style('Heading1', 'heading 1', `<w:keepNext/><w:pBdr><w:bottom w:val="single" w:sz="6" w:space="2" w:color="${LINE_COLOR}"/></w:pBdr>`
                + '<w:spacing w:before="320" w:after="120"/><w:outlineLvl w:val="0"/>', `<w:b/><w:color w:val="${TITLE_COLOR}"/><w:sz w:val="26"/>`)
            + style('Small', 'Small', '', `<w:color w:val="${SMALL_COLOR}"/><w:sz w:val="17"/>`)
            + style('ListBullet', 'List Bullet', '<w:numPr><w:numId w:val="1"/></w:numPr><w:spacing w:after="60"/>', '')
            + style('TableText', 'Table Text', '<w:spacing w:before="40" w:after="40"/>', '<w:sz w:val="18"/>')
            + `${style('TableHeading', 'Table Heading', '<w:keepNext/>', '<w:b/>', 'TableText')}</w:styles>`,
        'word/numbering.xml': `${XML}<w:numbering ${namespaces}><w:abstractNum w:abstractNumId="0"><w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="bullet"/><w:lvlText w:val="•"/><w:lvlJc w:val="left"/>`
            + '<w:pPr><w:ind w:left="400" w:hanging="260"/></w:pPr></w:lvl></w:abstractNum><w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num></w:numbering>',
        'word/footer.xml': `${XML}<w:ftr ${namespaces}>${paragraph('Small', `${run(`${report.page} `)}${field('PAGE')}${run(' / ')}${field('NUMPAGES')}`, '<w:jc w:val="right"/>')}</w:ftr>`,
        ...Object.fromEntries(Array.from(images.values(), ({ name, data }) => [`word/media/${name}`, data])),
    });
}

/**
 * Write a report in ODT
 * @param {Report} report - The report
 * @returns {Uint8Array} The file
 */
export function toOdt(report) {
    const images = imageFiles(report);
    const cm = value => `${value.toFixed(3)}cm`;
    let frames = 0;
    const frame = (key, width, height, alt) => `<draw:frame draw:name="Image ${++frames}" draw:style-name="Frame" text:anchor-type="as-char" svg:width="${cm(width)}" svg:height="${cm(height)}">`
        + `<draw:image xlink:href="Pictures/${images.get(key).name}" xlink:type="simple" xlink:show="embed" xlink:actuate="onLoad"/>${alt ? `<svg:desc>${escape(alt)}</svg:desc>` : ''}</draw:frame>`;
    const paragraph = (style, content) => `<text:p text:style-name="${style}">${content}</text:p>`;
    const tableStyles = [];
    const table = ({ columns, rows }) => {
        const name = `Table${tableStyles.length + 1}`;
        tableStyles.push(`<style:style style:name="${name}" style:family="table"><style:table-properties style:width="${cm(columns.reduce((sum, { width }) => sum + width, 0) * TEXT_WIDTH)}" table:align="left"`
            + ` style:may-break-between-rows="${rows.length > WHOLE_ROWS}" fo:margin-bottom="0.3cm"/></style:style>`
            + columns.map(({ width }, index) => `<style:style style:name="${name}.${index}" style:family="table-column"><style:table-column-properties style:column-width="${cm(width * TEXT_WIDTH)}"/></style:style>`).join(''));
        const row = (cells, header) => `<table:table-row table:style-name="Row">${cells.map((content, index) => {
            const { right, width } = columns[index];
            const inside = content?.bar === undefined ? escape(content) : frame(content.color, barWidth(content.bar, width), BAR_HEIGHT, '');
            return `<table:table-cell table:style-name="${header ? 'HeadCell' : 'Cell'}" office:value-type="string">${paragraph(`Table_20_${header ? 'Heading' : 'Text'}${right ? '_20_Right' : ''}`, inside)}</table:table-cell>`;
        }).join('')}</table:table-row>`;
        return `<table:table table:name="${name}" table:style-name="${name}">${columns.map((_, index) => `<table:table-column table:style-name="${name}.${index}"/>`).join('')}`
            + (columns.some(({ title }) => title) ? `<table:table-header-rows>${row(columns.map(({ title }) => title ?? ''), true)}</table:table-header-rows>` : '')
            + `${rows.map(cells => row(cells, false)).join('')}</table:table>`;
    };
    const styles = { title: 'Title', text: 'Standard', small: 'Small' };
    const body = report.blocks.map((block, index) => {
        if (block.type === 'table') {
            return table(block);
        }
        if (block.type === 'list') {
            return `<text:list text:style-name="Bullets">${block.items.map(item => `<text:list-item>${paragraph('List', escape(item))}</text:list-item>`).join('')}</text:list>`;
        }
        if (block.type === 'image') {
            const { width, height } = imageSize(block);
            return paragraph(beforeTable(report, index) ? 'Chart' : 'Standard', frame(block, width, height, block.alt));
        }
        return block.type === 'heading'
            ? `<text:h text:style-name="Heading_20_1" text:outline-level="1">${escape(block.text)}</text:h>`
            : paragraph(styles[block.type], escape(block.text));
    }).join('');

    const oasis = 'urn:oasis:names:tc:opendocument:xmlns';
    const namespaces = ['office', 'text', 'table', 'style', 'meta'].map(name => `xmlns:${name}="${oasis}:${name}:1.0"`).join(' ')
        + ` xmlns:draw="${oasis}:drawing:1.0" xmlns:fo="${oasis}:xsl-fo-compatible:1.0" xmlns:svg="${oasis}:svg-compatible:1.0"`
        + ' xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:dc="http://purl.org/dc/elements/1.1/" office:version="1.3"';
    const style = (name, paragraphRules, textRules, parent = 'Standard') => `<style:style style:name="${name.replaceAll(' ', '_20_')}" style:display-name="${name}" style:family="paragraph"`
        + `${name === 'Standard' ? '' : ` style:parent-style-name="${parent}"`}${name === 'Heading 1' ? ' style:default-outline-level="1"' : ''}>`
        + `<style:paragraph-properties ${paragraphRules}/><style:text-properties ${textRules}/></style:style>`;
    const [language, country = 'none'] = report.lang.split('-');
    const cellStyle = (name, background) => `<style:style style:name="${name}" style:family="table-cell"><style:table-cell-properties style:vertical-align="middle" fo:padding-top="0.08cm" fo:padding-bottom="0.08cm"`
        + ` fo:padding-left="${CELL_SPACE}cm" fo:padding-right="${CELL_SPACE}cm" fo:border-bottom="0.5pt solid #${LINE_COLOR}"${background ? ` fo:background-color="#${background}"` : ''}/></style:style>`;
    const files = {
        mimetype: 'application/vnd.oasis.opendocument.text',
        'content.xml': `${XML}<office:document-content ${namespaces}><office:automatic-styles>${tableStyles.join('')}`
            + '<style:style style:name="Row" style:family="table-row"><style:table-row-properties fo:keep-together="always"/></style:style>'
            + `${cellStyle('Cell')}${cellStyle('HeadCell', HEADER_COLOR)}`
            + '<style:style style:name="Frame" style:family="graphic"><style:graphic-properties style:vertical-pos="middle" style:vertical-rel="text" fo:border="none"/></style:style>'
            + '<text:list-style style:name="Bullets"><text:list-level-style-bullet text:level="1" text:bullet-char="•"><style:list-level-properties text:list-level-position-and-space-mode="label-alignment">'
            + '<style:list-level-label-alignment text:label-followed-by="listtab" text:list-tab-stop-position="0.7cm" fo:text-indent="-0.45cm" fo:margin-left="0.7cm"/></style:list-level-properties></text:list-level-style-bullet></text:list-style>'
            + `</office:automatic-styles><office:body><office:text>${body}</office:text></office:body></office:document-content>`,
        'styles.xml': `${XML}<office:document-styles ${namespaces}><office:styles>`
            + `<style:default-style style:family="paragraph"><style:text-properties fo:font-family="Arial" fo:font-size="10pt" fo:language="${escape(language)}" fo:country="${escape(country)}"/></style:default-style>`
            + style('Standard', 'fo:margin-bottom="0.2cm"', 'fo:font-family="Arial"')
            + style('Title', 'fo:margin-bottom="0.15cm"', `fo:font-size="22pt" fo:color="#${TITLE_COLOR}"`)
            + style('Heading 1', `fo:margin-top="0.55cm" fo:margin-bottom="0.2cm" fo:padding-bottom="0.07cm" fo:border-bottom="0.75pt solid #${LINE_COLOR}"`
                + ' fo:keep-with-next="always"', `fo:font-size="13pt" fo:font-weight="bold" fo:color="#${TITLE_COLOR}"`)
            + style('Small', 'fo:margin-bottom="0.2cm"', `fo:font-size="8.5pt" fo:color="#${SMALL_COLOR}"`)
            + style('Chart', 'fo:margin-bottom="0.2cm" fo:keep-with-next="always"', 'fo:font-size="10pt"')
            + style('List', 'fo:margin-bottom="0.1cm"', 'fo:font-size="10pt"')
            + ['', ' Right'].map(side => {
                const align = side ? 'fo:text-align="end"' : 'fo:text-align="start"';
                return style(`Table Text${side}`, `fo:margin-bottom="0cm" ${align}`, 'fo:font-size="9pt"')
                    + style(`Table Heading${side}`, `fo:margin-bottom="0cm" fo:keep-with-next="always" ${align}`, 'fo:font-size="9pt" fo:font-weight="bold"');
            }).join('')
            + style('Footer', 'fo:text-align="end"', `fo:font-size="8.5pt" fo:color="#${SMALL_COLOR}"`)
            + `</office:styles><office:automatic-styles><style:page-layout style:name="A4"><style:page-layout-properties fo:page-width="21cm" fo:page-height="29.7cm" style:print-orientation="portrait" fo:margin="${MARGIN}cm" fo:margin-bottom="1cm"/>`
            + '<style:footer-style><style:header-footer-properties fo:min-height="1cm" fo:margin-top="0.4cm"/></style:footer-style></style:page-layout></office:automatic-styles>'
            + '<office:master-styles><style:master-page style:name="Standard" style:page-layout-name="A4"><style:footer>'
            + `${paragraph('Footer', `${escape(report.page)} <text:page-number text:select-page="current">1</text:page-number> / <text:page-count>1</text:page-count>`)}`
                + `</style:footer></style:master-page></office:master-styles></office:document-styles>`,
        'meta.xml': `${XML}<office:document-meta ${namespaces}><office:meta><dc:title>${escape(report.title)}</dc:title><dc:language>${escape(report.lang)}</dc:language></office:meta></office:document-meta>`,
        ...Object.fromEntries(Array.from(images.values(), ({ name, data }) => [`Pictures/${name}`, data])),
    };
    const entry = (path, type) => `<manifest:file-entry manifest:full-path="${path}" manifest:media-type="${type}"/>`;
    files['META-INF/manifest.xml'] = `${XML}<manifest:manifest xmlns:manifest="${oasis}:manifest:1.0" manifest:version="1.3">${entry('/', files.mimetype)}`
        + `${Object.keys(files).filter(name => name !== 'mimetype').map(name => entry(name, name.endsWith('.png') ? 'image/png' : 'text/xml')).join('')}</manifest:manifest>`;
    return zip(files);
}
