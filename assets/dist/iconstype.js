const ICON_PATTERN = /^[a-z0-9]+(?:-[a-z0-9]+)*:[a-z0-9]+(?:-[a-z0-9]+)*$/;
const SEARCH_DELAY = 250;
const CARD_GAP = 4;
const SUPPORTS_ANCHOR = typeof CSS !== 'undefined' && CSS.supports('position-anchor', '--iconstype');
const connected = new WeakMap();
let instanceCount = 0;

function readDatasetOptions(element) {
    return {
        setsUrl: element.dataset.iconstypeSetsUrl,
        searchUrl: element.dataset.iconstypeSearchUrl,
        browseUrl: element.dataset.iconstypeBrowseUrl,
        svgUrl: element.dataset.iconstypeSvgUrl,
        iconSets: element.dataset.iconstypeIconSets,
        defaultIconSet: element.dataset.iconstypeDefaultIconSet,
        displayAllIcons: element.dataset.iconstypeDisplayAllIcons !== '0',
    };
}

function urlWith(base, parameters) {
    const url = new URL(base, window.location.href);
    Object.entries(parameters).forEach(([name, value]) => url.searchParams.set(name, value));
    return url;
}

function debounce(callback, delay) {
    let timer;
    const debounced = (...parameters) => {
        clearTimeout(timer);
        timer = setTimeout(() => callback(...parameters), delay);
    };
    debounced.cancel = () => clearTimeout(timer);
    return debounced;
}

function clamp(value, minimum, maximum) {
    return Math.max(minimum, Math.min(value, maximum));
}

function searchWords(text) {
    return text.replaceAll('-', ' ').trim();
}

export function parseQuery(value, prefixes) {
    const [first, ...rest] = value.trim().split(':');
    if (!rest.length) {
        return { prefix: null, query: searchWords(first) };
    }
    return { prefix: prefixes.includes(first) ? first : null, query: searchWords(rest.join(' ')) };
}

function foldText(text) {
    return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
}

export function filterSets(sets, query) {
    const words = foldText(query).split(/\s+/).filter(Boolean);
    return sets.filter((set) => words.every((word) => foldText(`${set.name} ${set.prefix}`).includes(word)));
}

export function iconLabel(name, animated, animatedLabel) {
    return animated ? `${name} (${animatedLabel})` : name;
}

export function pauseSvg(svg) {
    svg.setAttribute('data-iconstype-paused', '');
    svg.pauseAnimations?.();
}

export function replaySvg(svg) {
    const fresh = svg.cloneNode(true);
    fresh.removeAttribute('data-iconstype-paused');
    svg.replaceWith(fresh);
    fresh.setCurrentTime?.(0);
    fresh.unpauseAnimations?.();
    return fresh;
}

function prefersReducedMotion() {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function pauseAnimatedWithin(container) {
    if (prefersReducedMotion()) {
        container.querySelectorAll('[data-animated] > svg').forEach(pauseSvg);
    }
}

export function isExternalChange(event, notifying) {
    return !event.isTrusted && !notifying;
}

export function isCommittable(value) {
    return value === '' || ICON_PATTERN.test(value);
}

export function nextActiveIndex(key, current, count, columns) {
    const targets = {
        ArrowDown: current === -1 ? 0 : current + columns,
        ArrowUp: current - columns,
        ArrowRight: current + 1,
        ArrowLeft: current - 1,
        Home: 0,
        End: count - 1,
    };
    const movesFromText = key === 'ArrowDown';
    if (!(key in targets) || count === 0 || (current === -1 && !movesFromText)) {
        return null;
    }
    const target = targets[key];
    if (target < 0) {
        return -1;
    }
    return target < count ? target : current;
}

export function cardPosition(anchor, card, viewport) {
    const below = anchor.bottom + CARD_GAP;
    const above = anchor.top - CARD_GAP - card.height;
    const fitsBelow = below + card.height <= viewport.height - CARD_GAP;
    const moreRoomBelow = viewport.height - anchor.bottom >= anchor.top;
    const top = fitsBelow || moreRoomBelow ? below : above;
    return {
        top: clamp(top, CARD_GAP, viewport.height - card.height - CARD_GAP),
        left: clamp(anchor.left, CARD_GAP, viewport.width - card.width - CARD_GAP),
    };
}

class SetPicker {
    constructor(element, select, callbacks) {
        this.select = select;
        this.callbacks = callbacks;
        this.root = element;
        this.button = element.querySelector('.iconstype-set-button');
        this.nameLabel = element.querySelector('.iconstype-set-name');
        this.panel = element.querySelector('.iconstype-set-panel');
        this.filter = element.querySelector('.iconstype-set-filter');
        this.list = element.querySelector('.iconstype-set-list');
        this.emptyLine = element.querySelector('.iconstype-set-empty');
        this.details = new Map();
        this.activeIndex = -1;
        this.listeners = [
            [this.button, 'click', () => this.toggle()],
            [this.filter, 'input', () => this.render()],
            [this.filter, 'keydown', (event) => this.onFilterKeydown(event)],
            [this.list, 'click', (event) => this.onListClick(event)],
            [this.list, 'mouseover', (event) => this.onListHover(event)],
        ];
    }

    connect() {
        this.listeners.forEach(([target, type, listener]) => target.addEventListener(type, listener));
    }

    disconnect() {
        this.listeners.forEach(([target, type, listener]) => target.removeEventListener(type, listener));
    }

    isOpen() {
        return !this.panel.hidden;
    }

    fill(sets) {
        sets.forEach((set) => this.details.set(set.prefix, set));
        this.showSelected();
    }

    showSelected() {
        this.nameLabel.textContent = this.select.selectedOptions[0]?.text ?? '';
    }

    toggle() {
        if (this.isOpen()) {
            this.close();
            this.button.focus();
            return;
        }
        this.open();
    }

    open() {
        this.panel.hidden = false;
        this.button.setAttribute('aria-expanded', 'true');
        this.root.classList.add('iconstype--choosing-set');
        this.filter.value = '';
        this.render();
        this.activate(Math.max(0, this.optionElements().findIndex((option) => option.dataset.prefix === this.select.value)));
        this.filter.focus();
        this.callbacks.resized();
    }

    close() {
        if (!this.isOpen()) {
            return;
        }
        this.panel.hidden = true;
        this.button.setAttribute('aria-expanded', 'false');
        this.root.classList.remove('iconstype--choosing-set');
        this.filter.removeAttribute('aria-activedescendant');
        this.callbacks.resized();
    }

    choices() {
        return Array.from(this.select.options).map((option) => ({ prefix: option.value, name: option.text, ...this.details.get(option.value) }));
    }

    render() {
        const choices = filterSets(this.choices(), this.filter.value);
        this.list.replaceChildren(...choices.map((choice, index) => this.optionElement(choice, index)));
        this.emptyLine.textContent = choices.length ? '' : this.emptyLine.dataset.empty;
        this.activeIndex = -1;
        this.activate(choices.length ? 0 : -1);
    }

    optionElement(choice, index) {
        const option = document.createElement('div');
        option.id = `${this.list.id}-${index}`;
        option.className = 'iconstype-set-option';
        option.dataset.prefix = choice.prefix;
        option.setAttribute('role', 'option');
        option.setAttribute('aria-selected', 'false');
        option.toggleAttribute('aria-current', choice.prefix === this.select.value);
        option.append(this.part('name', choice.name), this.part('prefix', choice.prefix), this.part('count', this.countText(choice.total)), this.samplesPart(choice.samples));
        if (choice.animated) {
            option.append(this.part('badge', this.list.dataset.animatedBadge));
        }
        return option;
    }

    part(name, text) {
        const part = document.createElement('span');
        part.className = `iconstype-set-option-${name}`;
        part.textContent = text;
        return part;
    }

    samplesPart(samples = []) {
        const part = this.part('samples', '');
        part.setAttribute('aria-hidden', 'true');
        part.innerHTML = samples.join('');
        return part;
    }

    countText(total) {
        if (total == null) {
            return '';
        }
        const count = new Intl.NumberFormat(document.documentElement.lang || undefined).format(total);
        return this.list.dataset.count.replace('%count%', count);
    }

    optionElements() {
        return Array.from(this.list.children);
    }

    activate(index) {
        const options = this.optionElements();
        options[this.activeIndex]?.setAttribute('aria-selected', 'false');
        this.activeIndex = index;
        const active = options[index];
        if (!active) {
            this.filter.removeAttribute('aria-activedescendant');
            return;
        }
        active.setAttribute('aria-selected', 'true');
        this.filter.setAttribute('aria-activedescendant', active.id);
        active.scrollIntoView({ block: 'nearest' });
    }

    onFilterKeydown(event) {
        const count = this.optionElements().length;
        const targets = { ArrowDown: this.activeIndex + 1, ArrowUp: this.activeIndex - 1, Home: 0, End: count - 1 };
        if (event.key in targets) {
            event.preventDefault();
            this.activate(clamp(targets[event.key], 0, count - 1));
            return;
        }
        this.onFilterCommand(event);
    }

    onFilterCommand(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            this.chooseActive();
            return;
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            this.close();
            this.button.focus();
            return;
        }
        if (event.key === 'Tab') {
            this.close();
        }
    }

    chooseActive() {
        const active = this.optionElements()[this.activeIndex];
        if (active) {
            this.choose(active.dataset.prefix);
        }
    }

    onListClick(event) {
        const option = event.target.closest('.iconstype-set-option');
        if (option) {
            this.choose(option.dataset.prefix);
        }
    }

    onListHover(event) {
        const option = event.target.closest('.iconstype-set-option');
        if (option) {
            this.activate(this.optionElements().indexOf(option));
        }
    }

    choose(prefix) {
        this.close();
        this.select.value = prefix;
        this.showSelected();
        this.select.dispatchEvent(new Event('change'));
        this.callbacks.chosen();
    }
}

class IconSearch {
    constructor(element, config) {
        this.element = element;
        this.config = config;
        this.prefixes = (config.iconSets || '').split(',').filter(Boolean);
        this.group = element.querySelector('.iconstype-group');
        this.input = element.querySelector('.iconstype-input');
        this.clearButton = element.querySelector('.iconstype-clear');
        this.trigger = element.querySelector('.iconstype-trigger');
        this.preview = element.querySelector('.iconstype-preview');
        this.card = element.querySelector('.iconstype-card');
        this.setSelect = element.querySelector('.iconstype-set');
        this.setPicker = new SetPicker(element, this.setSelect, { chosen: () => this.input.focus(), resized: () => this.placeCard() });
        this.status = element.querySelector('.iconstype-status');
        this.grid = element.querySelector('.iconstype-grid');
        this.footer = element.querySelector('.iconstype-footer-text');
        this.replayButton = element.querySelector('.iconstype-replay');
        this.committed = this.input.value.trim();
        this.notifying = false;
        this.activeIndex = -1;
        this.setsLoaded = null;
        this.requestController = null;
        this.previewController = null;
        this.browsing = null;
        this.loadingMore = false;
        this.moreRow = this.createMoreRow();
        this.moreObserver = null;
        this.debouncedSearch = debounce(() => this.search(), SEARCH_DELAY);
        this.debouncedPreview = debounce(() => this.refreshPreview(this.input.value.trim()), SEARCH_DELAY);
        this.onViewportChange = () => this.placeCard();
        this.listeners = [
            [this.input, 'click', () => this.openFromValue()],
            [this.input, 'input', (event) => this.onInputTyped(event)],
            [this.input, 'keydown', (event) => this.onInputKeydown(event)],
            [this.input, 'change', (event) => this.onExternalChange(event)],
            [this.group, 'mousedown', (event) => this.keepFocusOnInput(event)],
            [this.card, 'mousedown', (event) => this.keepFocusOnInput(event)],
            [this.trigger, 'click', () => this.toggle()],
            [this.clearButton, 'click', () => this.clear()],
            [this.setSelect, 'change', () => this.search()],
            [this.grid, 'click', (event) => this.onGridClick(event)],
            [this.replayButton, 'click', () => this.replayActive()],
            [this.grid, 'mouseover', (event) => this.onGridHover(event)],
            [this.element, 'keydown', (event) => this.onEscape(event)],
            [this.element, 'focusout', (event) => this.onFocusOut(event)],
        ];
    }

    connect() {
        this.listeners.forEach(([target, type, listener]) => target.addEventListener(type, listener));
        this.setPicker.connect();
        this.trigger.disabled = this.isLocked();
        this.anchorCard();
        this.moreObserver = new IntersectionObserver((entries) => this.onMoreRowSeen(entries), { root: this.grid, rootMargin: '0px 0px 96px 0px' });
        this.refreshClearButton();
        this.refreshPreview(this.committed);
    }

    disconnect() {
        this.close();
        this.listeners.forEach(([target, type, listener]) => target.removeEventListener(type, listener));
        this.setPicker.disconnect();
        this.debouncedSearch.cancel();
        this.debouncedPreview.cancel();
        this.moreObserver.disconnect();
    }

    anchorCard() {
        instanceCount += 1;
        const anchorName = `--iconstype-anchor-${instanceCount}`;
        this.group.style.setProperty('anchor-name', anchorName);
        this.card.style.setProperty('position-anchor', anchorName);
    }

    isOpen() {
        return this.card.matches(':popover-open');
    }

    isLocked() {
        return this.input.disabled || this.input.readOnly;
    }

    isSearching() {
        return this.grid.hasAttribute('aria-busy');
    }

    hasPendingEdit() {
        return this.input.value.trim() !== this.committed;
    }

    keepFocusOnInput(event) {
        if (!event.target.closest('input, select')) {
            event.preventDefault();
        }
    }

    toggle() {
        this.input.focus();
        this.replayPreview();
        if (this.isOpen()) {
            this.dismiss();
            return;
        }
        this.openFromValue();
    }

    async openFromValue() {
        if (this.isOpen() || this.isLocked()) {
            return;
        }
        this.open();
        this.input.select();
        this.showStatus('loading');
        await this.loadSetNames();
        this.syncSetWithValue();
        this.search();
    }

    open() {
        if (this.isOpen() || this.isLocked()) {
            return;
        }
        this.card.showPopover();
        this.setExpanded(true);
        window.addEventListener('scroll', this.onViewportChange, { capture: true, passive: true });
        window.addEventListener('resize', this.onViewportChange);
        this.loadSetNames();
        this.placeCard();
    }

    close() {
        if (!this.isOpen()) {
            return;
        }
        this.setPicker.close();
        this.card.hidePopover();
        this.setExpanded(false);
        window.removeEventListener('scroll', this.onViewportChange, { capture: true });
        window.removeEventListener('resize', this.onViewportChange);
        this.debouncedSearch.cancel();
        this.requestController?.abort();
        this.setActive(-1);
    }

    dismiss() {
        this.close();
        this.settle();
    }

    settle() {
        if (isCommittable(this.input.value.trim())) {
            this.committed = this.input.value.trim();
            return;
        }
        this.restore();
    }

    restore() {
        if (!this.hasPendingEdit()) {
            return;
        }
        this.input.value = this.committed;
        this.refreshClearButton();
        this.refreshPreview(this.committed);
        this.notifyChange();
    }

    setExpanded(expanded) {
        [this.input, this.trigger].forEach((element) => element.setAttribute('aria-expanded', String(expanded)));
    }

    placeCard() {
        if (SUPPORTS_ANCHOR || !this.isOpen()) {
            return;
        }
        const viewport = { width: document.documentElement.clientWidth, height: document.documentElement.clientHeight };
        const position = cardPosition(this.group.getBoundingClientRect(), this.card.getBoundingClientRect(), viewport);
        this.card.style.top = `${position.top}px`;
        this.card.style.left = `${position.left}px`;
    }

    onFocusOut(event) {
        if (!this.element.contains(event.relatedTarget)) {
            this.dismiss();
        }
    }

    onEscape(event) {
        if (event.key !== 'Escape' || !(this.isOpen() || this.hasPendingEdit())) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        this.close();
        this.restore();
        this.input.focus();
    }

    onInputTyped(event) {
        if (!event.isTrusted) {
            return;
        }
        this.refreshClearButton();
        this.open();
        this.setPicker.close();
        this.setActive(-1);
        this.grid.setAttribute('aria-busy', 'true');
        this.syncSetWithValue();
        this.debouncedSearch();
        if (ICON_PATTERN.test(this.input.value.trim())) {
            this.debouncedPreview();
        }
    }

    onInputKeydown(event) {
        if (event.key === 'Enter') {
            this.onEnter(event);
            return;
        }
        if (event.key === 'ArrowDown' && (event.altKey || !this.isOpen())) {
            event.preventDefault();
            this.openFromValue();
            return;
        }
        this.moveActive(event);
    }

    moveActive(event) {
        const target = nextActiveIndex(event.key, this.activeIndex, this.optionElements().length, this.columnCount());
        if (!this.isOpen() || this.isSearching() || target === null) {
            return;
        }
        event.preventDefault();
        this.setActive(target);
    }

    onEnter(event) {
        if (!this.isOpen()) {
            return;
        }
        event.preventDefault();
        const active = this.optionElements()[this.activeIndex];
        if (active && !this.isSearching()) {
            this.chooseOption(active);
            return;
        }
        if (isCommittable(this.input.value.trim())) {
            this.dismiss();
            return;
        }
        if (!this.isSearching()) {
            this.setActive(0);
        }
    }

    syncSetWithValue() {
        const { prefix } = parseQuery(this.input.value, this.prefixes);
        if (prefix) {
            this.setSelect.value = prefix;
            this.setPicker.showSelected();
        }
    }

    loadSetNames() {
        this.setsLoaded ??= fetch(urlWith(this.config.setsUrl, {}))
            .then((response) => (response.ok ? response.json() : Promise.reject(response)))
            .then((sets) => this.fillSets(sets))
            .catch(() => {
                this.setsLoaded = null;
            });
        return this.setsLoaded;
    }

    fillSets(sets) {
        const selected = this.setSelect.value;
        this.prefixes = sets.map((set) => set.prefix);
        this.setSelect.replaceChildren(this.setSelect.options[0], ...sets.map((set) => new Option(set.name, set.prefix)));
        this.setSelect.value = this.prefixes.includes(selected) ? selected : '';
        this.setPicker.fill(sets);
    }

    async search() {
        this.debouncedSearch.cancel();
        const { query } = parseQuery(this.input.value, this.prefixes);
        if (query) {
            this.searchIcons(query);
            return;
        }
        if (!this.config.displayAllIcons) {
            this.showResults([], 'hint');
            return;
        }
        this.browse();
    }

    async searchIcons(query) {
        const icons = await this.fetchFirstPage(this.config.searchUrl, { query, prefixes: this.setSelect.value });
        if (icons) {
            this.showResults(icons, icons.length ? 'results' : 'empty');
        }
    }

    async browse() {
        const prefix = this.setSelect.value || this.config.defaultIconSet || '';
        const page = await this.fetchFirstPage(this.config.browseUrl, { prefix, offset: 0 });
        if (page) {
            this.showResults(page.icons, 'browse', { count: page.total, set: page.name }, page);
        }
    }

    async fetchFirstPage(base, parameters) {
        this.requestController?.abort();
        this.requestController = new AbortController();
        this.showStatus('loading');
        this.grid.setAttribute('aria-busy', 'true');
        try {
            return await this.fetchJson(base, parameters);
        } catch (error) {
            this.failUnlessAborted(error);
            return null;
        }
    }

    async fetchJson(base, parameters) {
        const response = await fetch(urlWith(base, parameters), { signal: this.requestController.signal, headers: { Accept: 'application/json' } });
        if (!response.ok) {
            throw new Error(`Icon request failed with status ${response.status}`);
        }
        return response.json();
    }

    failUnlessAborted(error) {
        if (error.name !== 'AbortError') {
            this.showResults([], 'error');
        }
    }

    onMoreRowSeen(entries) {
        if (entries.some((entry) => entry.isIntersecting)) {
            this.loadMore();
        }
    }

    async loadMore() {
        if (this.loadingMore || this.browsing?.next == null) {
            return;
        }
        this.loadingMore = true;
        try {
            const page = await this.fetchJson(this.config.browseUrl, { prefix: this.browsing.prefix, offset: this.browsing.next });
            this.appendOptions(page.icons);
            this.browsing.next = page.next;
        } catch (error) {
            this.stopBrowsingUnlessAborted(error);
        }
        this.loadingMore = false;
        this.refreshMoreRow();
    }

    stopBrowsingUnlessAborted(error) {
        if (error.name !== 'AbortError') {
            this.browsing.next = null;
        }
    }

    createMoreRow() {
        const row = document.createElement('div');
        row.className = 'iconstype-more';
        row.setAttribute('role', 'none');
        row.setAttribute('aria-hidden', 'true');
        row.textContent = this.status.dataset.loading;
        return row;
    }

    refreshMoreRow() {
        this.moreObserver.disconnect();
        this.moreRow.remove();
        if (this.browsing?.next == null) {
            return;
        }
        this.grid.append(this.moreRow);
        this.moreObserver.observe(this.moreRow);
    }

    appendOptions(icons) {
        const start = this.optionElements().length;
        const options = icons.map((icon, index) => this.optionElement(icon, start + index));
        this.moreRow.before(...options);
        options.forEach(pauseAnimatedWithin);
    }

    showStatus(state, details = {}) {
        this.element.dataset.iconstypeState = state;
        this.status.textContent = this.status.dataset[state].replace('%count%', details.count ?? 0).replace('%set%', details.set ?? '');
        this.placeCard();
    }

    showResults(icons, state, details = { count: icons.length }, page = null) {
        this.grid.removeAttribute('aria-busy');
        this.browsing = page && { prefix: page.prefix, next: page.next };
        this.activeIndex = -1;
        this.grid.replaceChildren(...icons.map((icon, index) => this.optionElement(icon, index)));
        pauseAnimatedWithin(this.grid);
        this.grid.scrollTop = 0;
        this.showStatus(state, details);
        this.setActive(-1);
        this.refreshMoreRow();
    }

    optionElement(icon, index) {
        const option = document.createElement('div');
        option.id = `${this.grid.id}-${index}`;
        option.className = 'iconstype-option';
        option.dataset.icon = icon.name;
        option.title = icon.name;
        option.setAttribute('role', 'option');
        option.setAttribute('aria-label', iconLabel(icon.name, icon.animated, this.grid.dataset.animatedLabel));
        option.setAttribute('aria-selected', 'false');
        option.toggleAttribute('aria-current', icon.name === this.committed);
        option.toggleAttribute('data-animated', Boolean(icon.animated));
        option.innerHTML = icon.svg;
        return option;
    }

    optionElements() {
        return Array.from(this.grid.querySelectorAll(':scope > .iconstype-option'));
    }

    setActive(index) {
        const options = this.optionElements();
        const changed = index !== this.activeIndex;
        options[this.activeIndex]?.setAttribute('aria-selected', 'false');
        this.activeIndex = index;
        const active = options[index];
        this.footer.textContent = active ? active.dataset.icon : this.status.textContent;
        this.replayButton.hidden = !active?.hasAttribute('data-animated');
        if (changed) {
            this.replayActive();
        }
        if (!active) {
            this.input.removeAttribute('aria-activedescendant');
            return;
        }
        active.setAttribute('aria-selected', 'true');
        this.input.setAttribute('aria-activedescendant', active.id);
        active.scrollIntoView({ block: 'nearest' });
    }

    onGridClick(event) {
        const option = event.target.closest('.iconstype-option');
        if (option) {
            this.chooseOption(option);
        }
    }

    replayActive() {
        const active = this.optionElements()[this.activeIndex];
        if (active?.hasAttribute('data-animated')) {
            replaySvg(active.querySelector('svg'));
        }
    }

    replayPreview() {
        const svg = this.preview.querySelector('svg');
        if (svg && this.element.classList.contains('iconstype--animated-preview')) {
            replaySvg(svg);
        }
    }

    chooseOption(option) {
        this.choose(option.dataset.icon, option.innerHTML, option.hasAttribute('data-animated'));
    }

    onGridHover(event) {
        const option = event.target.closest('.iconstype-option');
        if (option) {
            this.setActive(this.optionElements().indexOf(option));
        }
    }

    choose(name, svg, animated) {
        this.input.value = name;
        this.committed = name;
        this.previewController?.abort();
        this.debouncedPreview.cancel();
        this.showPreview(svg, animated);
        this.refreshClearButton();
        this.close();
        this.notifyChange();
    }

    clear() {
        this.input.value = '';
        this.committed = '';
        this.showPreview('');
        this.refreshClearButton();
        this.notifyChange();
        this.input.focus();
        if (this.isOpen()) {
            this.search();
        }
    }

    notifyChange() {
        this.notifying = true;
        this.input.dispatchEvent(new Event('input', { bubbles: true }));
        this.input.dispatchEvent(new Event('change', { bubbles: true }));
        this.notifying = false;
    }

    onExternalChange(event) {
        if (!isExternalChange(event, this.notifying)) {
            return;
        }
        this.close();
        this.committed = this.input.value.trim();
        this.refreshClearButton();
        this.refreshPreview(this.committed);
    }

    refreshClearButton() {
        this.clearButton.hidden = this.input.value.trim() === '' || this.isLocked();
    }

    async refreshPreview(icon) {
        this.previewController?.abort();
        if (!ICON_PATTERN.test(icon)) {
            this.showPreview('');
            return;
        }
        this.previewController = new AbortController();
        try {
            const response = await fetch(urlWith(this.config.svgUrl, { icon }), { signal: this.previewController.signal });
            const data = response.ok ? await response.json() : {};
            this.showPreview(data.svg, data.animated);
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.showPreview('');
            }
        }
    }

    pausePreviewIfReduced() {
        const svg = this.preview.querySelector('svg');
        if (svg && this.element.classList.contains('iconstype--animated-preview') && prefersReducedMotion()) {
            pauseSvg(svg);
        }
    }

    showPreview(svg, animated = false) {
        this.preview.innerHTML = svg || '';
        this.element.classList.toggle('iconstype--animated-preview', Boolean(svg && animated));
        this.pausePreviewIfReduced();
        this.element.classList.toggle('iconstype--has-preview', Boolean(svg));
    }

    columnCount() {
        const columns = getComputedStyle(this.grid).gridTemplateColumns.split(' ').filter(Boolean);
        return Math.max(1, columns.length);
    }
}

export function connectIconSearch(element, options = readDatasetOptions(element)) {
    if (connected.has(element)) {
        return connected.get(element);
    }
    const iconSearch = new IconSearch(element, options);
    iconSearch.connect();
    const handle = {
        disconnect() {
            iconSearch.disconnect();
            connected.delete(element);
        },
    };
    connected.set(element, handle);
    return handle;
}

function connectWithin(node) {
    if (!(node instanceof Element)) {
        return;
    }
    if (node.matches('[data-iconstype]')) {
        connectIconSearch(node);
    }
    node.querySelectorAll('[data-iconstype]').forEach((element) => connectIconSearch(element));
}

export function startIconSearch(root = document) {
    root.querySelectorAll('[data-iconstype]').forEach((element) => connectIconSearch(element));
    const observer = new MutationObserver((mutations) => {
        mutations.forEach((mutation) => mutation.addedNodes.forEach(connectWithin));
    });
    observer.observe(root, { childList: true, subtree: true });
    return observer;
}
