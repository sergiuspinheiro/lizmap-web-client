/**
 * Page of a story map: each step of the text shows its view of a map
 * @module story.js
 * @copyright 2026 3Liz
 * @license MPL-2.0
 */

import { html, render } from 'lit-html';
import { format, mapStep, visibleLegend } from './modules/Story.js';
import StoryMaps from './modules/StoryMaps.js';

const { maps, texts } = JSON.parse(document.getElementById('lizmap-vars').textContent).lizmapStory;
const $ = id => document.getElementById(id);
const story = document.querySelector('.story');
const steps = [...document.querySelectorAll('.story-step')];
const smallScreen = matchMedia('(max-width: 800px)');
let current = -1;

/**
 * Show the message of the map
 * @param {string} message - the message, empty to hide it
 */
const setStatus = message => {
    $('story-status').textContent = message;
};

/**
 * Show the legend of the current step
 * @param {object} mainLizmap - Lizmap in the frame of the map
 */
const renderLegend = mainLizmap => {
    if (!maps[current]?.legend || storyMaps.current !== mainLizmap) {
        return;
    }
    render(html`<ul>${visibleLegend(mainLizmap.state).map(layer => html`<li>
        ${layer.icon ? html`<img src=${layer.icon} alt="">` : ''}${layer.title}
        ${layer.entries.length ? html`<ul>${layer.entries.map(entry => html`<li>
            <img src=${entry.icon} alt="">${entry.title}</li>`)}</ul>` : ''}
    </li>`)}</ul>`, steps[current].querySelector('.story-legend'));
};

const storyMaps = $('story-frames') ? new StoryMaps($('story-frames'), {
    reader: true,
    title: document.querySelector('.story-map').getAttribute('aria-label'),
    onSymbology: renderLegend,
}) : null;

/**
 * Show the map of the current step
 * @returns {Promise<void>}
 */
const showMap = async () => {
    if (!storyMaps) {
        return;
    }
    const map = maps[mapStep(maps, current)];
    $('story-full').hidden = !!map.denied;
    if (map.denied) {
        storyMaps.hide();
        setStatus(texts['map.denied']);
        return;
    }
    $('story-full').href = map.view ? `${map.url}#${map.view}` : map.url;
    if (!storyMaps.isOpen(map.embedUrl)) {
        setStatus(texts['map.loading']);
    } else {
        setStatus('');
    }
    try {
        const mainLizmap = await storyMaps.show(map.embedUrl, map.view);
        if (mainLizmap) {
            setStatus('');
            renderLegend(mainLizmap);
        }
    } catch {
        setStatus(texts['map.error']);
    }
};

/**
 * Make a step the current one
 * @param {number} index - the index of the step
 */
const activate = index => {
    if (index === current || !steps[index]) {
        return;
    }
    current = index;
    steps.forEach((step, i) => step.classList.toggle('story-step-active', i === index));
    $('story-count').textContent = format(texts.count, index + 1, steps.length);
    $('story-previous').disabled = index === 0;
    $('story-next').disabled = index === steps.length - 1;
    showMap();
};

const inSlides = () => story.classList.contains('story-in-slides');

// The current step is the one crossing a line of the part of the screen used by the text
let observer;
const observe = () => {
    observer?.disconnect();
    observer = new IntersectionObserver(entries => {
        if (inSlides()) return;
        for (const entry of entries) {
            if (entry.isIntersecting) activate(steps.indexOf(entry.target));
        }
    }, { rootMargin: smallScreen.matches && storyMaps ? '-70% 0px -29% 0px' : '-50% 0px -49% 0px' });
    steps.forEach(step => observer.observe(step));
};

const setSlides = on => {
    story.classList.toggle('story-in-slides', on);
    $('story-controls').hidden = !on;
    $('story-slides').setAttribute('aria-pressed', on);
    $('story-slides').textContent = on ? texts['slides.stop'] : texts.slides;
    if (on) {
        scrollTo(0, 0);
    } else {
        steps[current].scrollIntoView({ block: 'center' });
    }
};

const go = move => activate(Math.min(steps.length - 1, Math.max(0, current + move)));

if (steps.length) {
    $('story-slides').hidden = false;
    $('story-slides').addEventListener('click', () => setSlides(!inSlides()));
    $('story-previous').addEventListener('click', () => go(-1));
    $('story-next').addEventListener('click', () => go(1));
    addEventListener('keydown', event => {
        if (!inSlides()) return;
        if (event.key === 'ArrowRight' || event.key === 'PageDown') go(1);
        if (event.key === 'ArrowLeft' || event.key === 'PageUp') go(-1);
    });
    activate(0);
    observe();
    smallScreen.addEventListener('change', observe);
} else if (storyMaps) {
    setStatus('');
}
