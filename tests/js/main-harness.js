/**
 * Runs assets/js/main.js against a tiny fake DOM and checks its behaviour:
 * tag filters, prefixed class names, captions and reduced-motion autoplay.
 *
 * Usage: node tests/js/main-harness.js   (exits 1 on failure)
 * Run by tests/frontend-test.php.
 */
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');

const source = fs.readFileSync(path.join(__dirname, '..', '..', 'assets', 'js', 'main.js'), 'utf8');
const failures = [];
function check(condition, message) {
    if (!condition) {
        failures.push(message);
    }
}

class FakeClassList {
    constructor(el) { this.el = el; }
    list() { return (this.el.className || '').split(/\s+/).filter(Boolean); }
    contains(name) { return this.list().includes(name); }
    add(name) { if (!this.contains(name)) { this.el.className = this.list().concat(name).join(' '); } }
    remove(name) { this.el.className = this.list().filter((c) => c !== name).join(' '); }
    toggle(name, force) {
        const on = force === undefined ? !this.contains(name) : Boolean(force);
        if (on) { this.add(name); } else { this.remove(name); }
        return on;
    }
}

class FakeElement {
    constructor(tagName, attrs) {
        this.tagName = tagName.toUpperCase();
        this.attributes = {};
        this.children = [];
        this.parentNode = null;
        this.listeners = {};
        this.className = '';
        this.hidden = false;
        this.disabled = false;
        this.style = { removeProperty() {} };
        this.classList = new FakeClassList(this);
        this._text = '';
        Object.keys(attrs || {}).forEach((name) => this.setAttribute(name, attrs[name]));
    }
    setAttribute(name, value) {
        if (name === 'class') { this.className = String(value); return; }
        this.attributes[name] = String(value);
    }
    getAttribute(name) {
        if (name === 'class') { return this.className; }
        return Object.prototype.hasOwnProperty.call(this.attributes, name) ? this.attributes[name] : null;
    }
    hasAttribute(name) { return this.getAttribute(name) !== null; }
    removeAttribute(name) { delete this.attributes[name]; }
    appendChild(child) { child.parentNode = this; this.children.push(child); return child; }
    removeChild(child) { this.children = this.children.filter((c) => c !== child); child.parentNode = null; return child; }
    get firstChild() { return this.children[0] || null; }
    set textContent(value) { this.children = []; this._text = String(value); }
    get textContent() { return this._text + this.children.map((c) => c.textContent).join(''); }
    addEventListener(type, fn) { (this.listeners[type] = this.listeners[type] || []).push(fn); }
    dispatch(type) {
        const event = { type, target: this, key: '', preventDefault() {} };
        (this.listeners[type] || []).forEach((fn) => fn(event));
    }
    click() { this.dispatch('click'); }
    focus() { document.activeElement = this; }
    descendants() {
        return this.children.reduce((all, child) => all.concat(child, child.descendants ? child.descendants() : []), []);
    }
    querySelectorAll(selector) {
        const cls = selector.replace(/^\./, '');
        return this.descendants().filter((el) => el.classList && el.classList.contains(cls));
    }
    querySelector(selector) { return this.querySelectorAll(selector)[0] || null; }
}

class FakeText {
    constructor(text) { this.textContent = text; }
}

let document;

function buildPage() {
    const container = new FakeElement('section', { class: 'ashbpg-ui ashbpg-container' });
    const nav = container.appendChild(new FakeElement('nav', { class: 'ashbpg-filters' }));
    // Mirrors the markup tests/shortcode-items-test.php checks the PHP emits.
    const filters = {};
    [['all', 'All', 'ashbpg-filter-btn ashbpg-pill ashbpg-active'], ['7', 'видео'], ['8', 'Hidden'], ['9', 'Featured']].forEach(([id, label, cls]) => {
        filters[id] = nav.appendChild(new FakeElement('button', { class: cls || 'ashbpg-filter-btn ashbpg-pill', 'data-filter': id, 'aria-pressed': id === 'all' ? 'true' : 'false' }));
        filters[id].textContent = label;
    });
    const status = nav.appendChild(new FakeElement('p', { class: 'ashbpg-filter-status ashbpg-sr-only', role: 'status', 'data-template': 'Projects shown: %d' }));
    const grid = container.appendChild(new FakeElement('div', { class: 'ashbpg-grid' }));
    const items = {
        first: grid.appendChild(new FakeElement('button', { class: 'ashbpg-item', 'data-tags': '7 8', 'data-title': 'First film', 'data-video': 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'data-caption': 'Client: Acme\nDirector: Someone' })),
        second: grid.appendChild(new FakeElement('button', { class: 'ashbpg-item', 'data-tags': '9', 'data-title': 'Second film', 'data-video': 'https://vimeo.com/123456' })),
        untagged: grid.appendChild(new FakeElement('button', { class: 'ashbpg-item', 'data-tags': '', 'data-title': 'Untagged film', 'data-video': 'https://example.test/clip.mp4' })),
        // A tag ID that only matches as a substring ("17" contains "7").
        lookalike: grid.appendChild(new FakeElement('button', { class: 'ashbpg-item', 'data-tags': '17 78', 'data-title': 'Lookalike film', 'data-video': 'https://vimeo.com/1' })),
        // A project with only an image: it opens too, showing the image and credits.
        still: grid.appendChild(new FakeElement('button', { class: 'ashbpg-item', 'data-tags': '', 'data-title': 'Still life', 'data-image': 'https://example.test/still-large.jpg', 'data-caption': 'Client: Gallery' })),
        // No video and no image: the pop-up still shows the title and credits.
        creditsOnly: grid.appendChild(new FakeElement('button', { class: 'ashbpg-item', 'data-tags': '', 'data-title': 'Credits only', 'data-caption': 'Director: Someone' })),
        unlisted: grid.appendChild(new FakeElement('button', { class: 'ashbpg-item', 'data-tags': '', 'data-title': 'Unlisted', 'data-video': 'https://vimeo.com/123456/abcdef1234' })),
        showcase: grid.appendChild(new FakeElement('button', { class: 'ashbpg-item', 'data-tags': '', 'data-title': 'Showcase', 'data-video': 'https://vimeo.com/showcase/111111/video/222222' })),
        channel: grid.appendChild(new FakeElement('button', { class: 'ashbpg-item', 'data-tags': '', 'data-title': 'Channel', 'data-video': 'https://vimeo.com/channels/staffpicks/333333' })),
        unlistedPlayer: grid.appendChild(new FakeElement('button', { class: 'ashbpg-item', 'data-tags': '', 'data-title': 'Unlisted player', 'data-video': 'https://player.vimeo.com/video/654321?h=0a1b2c3d' })),
        nocookie: grid.appendChild(new FakeElement('button', { class: 'ashbpg-item', 'data-tags': '', 'data-title': 'No cookie', 'data-video': 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ' }))
    };
    const modal = container.appendChild(new FakeElement('dialog', { class: 'ashbpg-modal', 'data-default-title': 'Portfolio project' }));
    modal.showModal = function () { this.open = true; };
    modal.close = function () { this.open = false; this.dispatch('close'); };
    modal.appendChild(new FakeElement('div', { class: 'ashbpg-modal-overlay' }));
    const content = modal.appendChild(new FakeElement('div', { class: 'ashbpg-modal-content' }));
    content.appendChild(new FakeElement('button', { class: 'ashbpg-modal-close' }));
    content.appendChild(new FakeElement('h2', { class: 'ashbpg-modal-title' }));
    const video = content.appendChild(new FakeElement('div', { class: 'ashbpg-video-container' }));
    const caption = content.appendChild(new FakeElement('div', { class: 'ashbpg-modal-caption' }));
    const title = content.querySelector('.ashbpg-modal-title');
    return { container, filters, items, modal, video, caption, title };
}

function run(reducedMotion) {
    const page = buildPage();
    let played = 0;
    document = {
        baseURI: 'https://example.test/work/',
        activeElement: null,
        body: { style: {} },
        contains() { return true; },
        addEventListener() {},
        createElement(tag) {
            const el = new FakeElement(tag);
            if (tag === 'video') {
                el.play = () => { played++; return { catch() {} }; };
            }
            return el;
        },
        createTextNode(text) { return new FakeText(text); },
        querySelectorAll(selector) { return selector === '.ashbpg-container' ? [page.container] : []; }
    };
    const window = {
        matchMedia(query) {
            return { matches: reducedMotion && /prefers-reduced-motion:\s*reduce/.test(query), addEventListener() {} };
        }
    };
    vm.runInNewContext(source, { window, document, URL, Array, Boolean, console });
    page.played = () => played;
    return page;
}

function visible(items) {
    return Object.keys(items).filter((key) => !items[key].hidden);
}

// --- Filters match data-tags by whole term ID. ---
let page = run(false);
page.filters['8'].click();
check(JSON.stringify(visible(page.items)) === JSON.stringify(['first']), 'Filtering by the tag "hidden" (ID 8) should show only the first item, showed: ' + visible(page.items));
check(page.items.second.classList.contains('is-filtered-out') && !page.items.first.classList.contains('is-filtered-out'), 'Filtered-out items should get is-filtered-out.');
page.filters['7'].click();
check(JSON.stringify(visible(page.items)) === JSON.stringify(['first']), 'Filtering by the non-Latin tag (ID 7) should show only the first item, not substring matches; showed: ' + visible(page.items));
page.filters['9'].click();
check(JSON.stringify(visible(page.items)) === JSON.stringify(['second']), 'Filtering by tag 9 should show only the second item, showed: ' + visible(page.items));
page.filters.all.click();
check(visible(page.items).length === Object.keys(page.items).length, 'The "All" filter should show every item.');
page.filters['8'].click();
const status = page.container.querySelector('.ashbpg-filter-status');
check(status && status.textContent === 'Projects shown: 1', 'After a filter, the status line must say how many projects show, got: ' + (status && status.textContent));
page.filters.all.click();

// --- Selected filter uses the prefixed class. ---
page.filters['9'].click();
check(page.filters['9'].classList.contains('ashbpg-active') && page.filters['9'].getAttribute('aria-pressed') === 'true', 'The selected filter should get ashbpg-active and aria-pressed="true".');
check(!page.filters.all.classList.contains('ashbpg-active'), 'Other filters should lose ashbpg-active.');
check(!Object.values(page.filters).some((b) => b.classList.contains('active')), 'The unprefixed "active" class must not be used.');

// --- Captions use prefixed classes. ---
page.items.first.click();
const blocks = page.caption.children;
check(blocks.length === 2 && blocks.every((b) => b.className === 'ashbpg-caption-block'), 'Caption lines should use ashbpg-caption-block, got: ' + blocks.map((b) => b.className));
const parts = blocks[0] ? blocks[0].children.filter((c) => c.className) : [];
check(parts.length === 2 && parts[0].className === 'ashbpg-caption-label' && parts[1].className === 'ashbpg-caption-value', 'Caption labels and values should use ashbpg-caption-label and ashbpg-caption-value.');

// --- Autoplay: on normally, off when the visitor prefers reduced motion. ---
const youtube = page.video.children[0];
check(youtube && /autoplay=1/.test(youtube.src), 'YouTube should autoplay when motion is allowed.');

function openAndGet(pageToUse, key) {
    pageToUse.modal.close();
    pageToUse.items[key].click();
    return pageToUse.video.children[0];
}
let vimeo = openAndGet(page, 'second');
check(vimeo && /autoplay=1/.test(vimeo.src) && /dnt=1/.test(vimeo.src), 'Vimeo should autoplay (with dnt=1) when motion is allowed.');
let file = openAndGet(page, 'untagged');
check(file && file.autoplay === true && page.played() === 1, 'Video files should autoplay when motion is allowed.');

// --- Projects without a video still open: image and credits. ---
page.modal.close();
page.items.still.click();
const still = page.video.children[0];
check(page.modal.open === true, 'An image-only project must open the pop-up.');
// The pop-up heading already names the project, so the image is not read twice.
check(still && still.tagName === 'IMG' && still.src === 'https://example.test/still-large.jpg' && still.alt === '', 'An image-only project must show its image with empty alt text (the heading names it), got: ' + (still && still.tagName + ' ' + still.src + ' ' + still.alt));
check(page.caption.children.length === 1 && page.title.textContent === 'Still life', 'An image-only project must show its title and credits.');
page.modal.close();
page.items.creditsOnly.click();
check(page.modal.open === true && page.video.children.length === 0 && page.caption.children.length === 1, 'A project with no video or image must still open with its credits.');

// --- Unlisted Vimeo links keep their privacy hash; youtube-nocookie links play. ---
let unlisted = openAndGet(page, 'unlisted');
check(unlisted && /player\.vimeo\.com\/video\/123456\?/.test(unlisted.src) && /[?&]h=abcdef1234(&|$)/.test(unlisted.src), 'An unlisted Vimeo link must pass its hash as h=, got: ' + (unlisted && unlisted.src));
let showcase = openAndGet(page, 'showcase');
check(showcase && /player\.vimeo\.com\/video\/222222\?/.test(showcase.src), 'A Vimeo showcase link must play the video, not the showcase, got: ' + (showcase && showcase.src));
showcase = openAndGet(page, 'channel');
check(showcase && /player\.vimeo\.com\/video\/333333\?/.test(showcase.src), 'A Vimeo channel link must play its video, got: ' + (showcase && showcase.src));
unlisted = openAndGet(page, 'unlistedPlayer');
check(unlisted && /video\/654321\?/.test(unlisted.src) && /[?&]h=0a1b2c3d(&|$)/.test(unlisted.src), 'A Vimeo player link must keep its h= hash, got: ' + (unlisted && unlisted.src));
const nocookie = openAndGet(page, 'nocookie');
check(nocookie && nocookie.tagName === 'IFRAME' && /^https:\/\/www\.youtube-nocookie\.com\/embed\/dQw4w9WgXcQ\?/.test(nocookie.src), 'A youtube-nocookie link must play in the YouTube player, got: ' + (nocookie && nocookie.tagName + ' ' + nocookie.src));

page = run(true);
page.items.first.click();
const calmYoutube = page.video.children[0];
check(calmYoutube && !/autoplay=1/.test(calmYoutube.src), 'YouTube must not autoplay when the visitor prefers reduced motion: ' + (calmYoutube && calmYoutube.src));
vimeo = openAndGet(page, 'second');
check(vimeo && !/autoplay=1/.test(vimeo.src) && /dnt=1/.test(vimeo.src), 'Vimeo must not autoplay when the visitor prefers reduced motion: ' + (vimeo && vimeo.src));
file = openAndGet(page, 'untagged');
check(file && file.autoplay !== true && page.played() === 0, 'Video files must not autoplay or be played when the visitor prefers reduced motion.');

if (failures.length) {
    process.stderr.write('main.js behaviour failed:\n- ' + failures.join('\n- ') + '\n');
    process.exit(1);
}
process.stdout.write('main.js behaviour passed.\n');
