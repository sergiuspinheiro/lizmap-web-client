/**
 * @module modules/ElementImage.js
 * @name ElementImage
 * @copyright 2027 3Liz
 * @license MPL-2.0
 */

const SVG_NS = 'http://www.w3.org/2000/svg';
const XHTML_NS = 'http://www.w3.org/1999/xhtml';

/**
 * The name of a file from a text, without the accents and the signs
 * @param {string} text - The text
 * @returns {string} The name, without extension
 */
export function fileName(text) {
    return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
}

/**
 * The rules of the style sheets of the page: an image cannot load them
 * @returns {string} The rules
 */
function pageRules() {
    return Array.from(document.styleSheets, sheet => {
        try {
            return Array.from(sheet.cssRules, rule => rule.cssText).join('\n');
        } catch {
            // The sheet of another site cannot be read
            return '';
        }
    }).join('\n');
}

/**
 * Draw an element of the page in a PNG image, as it is shown: its texts, its SVG and its canvases.
 * @param {HTMLElement} element - The element
 * @param {object} options - The options
 * @param {string} [options.hide] - Selector of what is not drawn
 * @param {string} [options.caption] - A text added below
 * @param {?number} [options.width] - The width of the element in the image, in pixels, when it is not the one in the page
 * @param {number} [options.scale] - Pixels of the image by pixel of the page
 * @returns {Promise<Blob>} The image
 */
export async function elementToPng(element, { hide = '', caption = '', width: asked = null, scale = 2 } = {}) {
    const width = asked ?? Math.ceil(element.getBoundingClientRect().width);
    const clone = element.cloneNode(true);

    // The copy of a canvas is empty
    const canvases = element.querySelectorAll('canvas');
    clone.querySelectorAll('canvas').forEach((copy, index) => {
        const image = document.createElement('img');
        const { offsetWidth, offsetHeight } = canvases[index];
        image.src = canvases[index].toDataURL();
        image.style.cssText = copy.style.cssText;
        // A canvas without style has the size of its pixels, before its transformation
        image.style.width ||= `${offsetWidth}px`;
        image.style.height ||= `${offsetHeight}px`;
        image.style.maxWidth = 'none';
        copy.replaceWith(image);
    });
    if (hide) {
        clone.querySelectorAll(hide).forEach(item => item.remove());
    }
    clone.style.margin = '0';
    if (caption) {
        const text = document.createElement('p');
        text.textContent = caption;
        text.style.cssText = 'margin: 0; padding: 0 1rem 0.75rem; font-size: 0.75rem;';
        clone.append(text);
    }

    // The ancestors with an id, used by the rules of the style sheets
    let root = clone;
    for (let parent = element.parentElement; parent && parent !== document.body; parent = parent.parentElement) {
        if (parent.id) {
            const box = document.createElement('div');
            box.id = parent.id;
            box.style.cssText = 'margin: 0; padding: 0;';
            // The colors chosen in the page
            for (const name of Array.from(parent.style).filter(property => property.startsWith('--'))) {
                box.style.setProperty(name, parent.style.getPropertyValue(name));
            }
            box.append(root);
            root = box;
        }
    }
    const style = getComputedStyle(element);
    const page = document.createElement('div');
    page.style.cssText = `width: ${width}px; background: #fff; color: ${style.color}; font: ${style.font};`;
    page.append(root);

    // Without some parts the height is another one
    const measure = page.cloneNode(true);
    measure.style.position = 'absolute';
    measure.style.visibility = 'hidden';
    document.body.append(measure);
    const height = Math.ceil(measure.getBoundingClientRect().height);
    measure.remove();

    const svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('width', width * scale);
    svg.setAttribute('height', height * scale);
    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
    const content = document.createElementNS(SVG_NS, 'foreignObject');
    content.setAttribute('width', width);
    content.setAttribute('height', height);
    const rules = document.createElementNS(XHTML_NS, 'style');
    rules.textContent = pageRules();
    content.append(rules, page);
    svg.append(content);

    const image = new Image();
    image.src = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(new XMLSerializer().serializeToString(svg))}`;
    await image.decode();
    const canvas = document.createElement('canvas');
    canvas.width = width * scale;
    canvas.height = height * scale;
    const context = canvas.getContext('2d');
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(image, 0, 0);
    return new Promise((resolve, reject) => {
        canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('The image cannot be made')), 'image/png');
    });
}
