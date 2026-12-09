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
        svgUrl: element.dataset.iconstypeSvgUrl,
        iconSets: element.dataset.iconstypeIconSets,
        defaultIconSet: element.dataset.iconstypeDefaultIconSet,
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
        this.status = element.querySelector('.iconstype-status');
        this.grid = element.querySelector('.iconstype-grid');
        this.footer = element.querySelector('.iconstype-footer');
        this.committed = this.input.value.trim();
        this.notifying = false;
        this.activeIndex = -1;
        this.setsLoaded = false;
        this.searchController = null;
        this.previewController = null;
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
            [this.grid, 'mouseover', (event) => this.onGridHover(event)],
            [this.element, 'keydown', (event) => this.onEscape(event)],
            [this.element, 'focusout', (event) => this.onFocusOut(event)],
        ];
    }

    connect() {
        this.listeners.forEach(([target, type, listener]) => target.addEventListener(type, listener));
        this.trigger.disabled = this.isLocked();
        this.anchorCard();
        this.refreshClearButton();
        this.refreshPreview(this.committed);
    }

    disconnect() {
        this.close();
        this.listeners.forEach(([target, type, listener]) => target.removeEventListener(type, listener));
        this.debouncedSearch.cancel();
        this.debouncedPreview.cancel();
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
        if (this.isOpen()) {
            this.dismiss();
            return;
        }
        this.openFromValue();
    }

    openFromValue() {
        if (this.isOpen() || this.isLocked()) {
            return;
        }
        this.open();
        this.input.select();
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
        this.card.hidePopover();
        this.setExpanded(false);
        window.removeEventListener('scroll', this.onViewportChange, { capture: true });
        window.removeEventListener('resize', this.onViewportChange);
        this.debouncedSearch.cancel();
        this.searchController?.abort();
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
            this.choose(active.dataset.icon, active.innerHTML);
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
        }
    }

    async loadSetNames() {
        if (this.setsLoaded || !this.prefixes.length) {
            return;
        }
        this.setsLoaded = true;
        const response = await fetch(urlWith(this.config.setsUrl, { prefixes: this.prefixes.join(',') })).catch(() => null);
        if (!response?.ok) {
            this.setsLoaded = false;
            return;
        }
        const sets = await response.json();
        sets.forEach((set) => this.renameOption(set));
    }

    renameOption(set) {
        const option = Array.from(this.setSelect.options).find((candidate) => candidate.value === set.prefix);
        if (option) {
            option.textContent = set.name;
        }
    }

    selectedPrefixes() {
        return this.setSelect.value ? [this.setSelect.value] : this.prefixes;
    }

    async search() {
        this.debouncedSearch.cancel();
        this.searchController?.abort();
        const { query } = parseQuery(this.input.value, this.prefixes);
        if (!query) {
            this.showResults([], 'hint');
            return;
        }
        this.searchController = new AbortController();
        this.showStatus('loading');
        this.grid.setAttribute('aria-busy', 'true');
        try {
            const url = urlWith(this.config.searchUrl, { query, prefixes: this.selectedPrefixes().join(',') });
            const response = await fetch(url, { signal: this.searchController.signal, headers: { Accept: 'application/json' } });
            if (!response.ok) {
                throw new Error(`Icon search failed with status ${response.status}`);
            }
            const icons = await response.json();
            this.showResults(icons, icons.length ? 'results' : 'empty');
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.showResults([], 'error');
            }
        }
    }

    showStatus(state, count = 0) {
        this.element.dataset.iconstypeState = state;
        this.status.textContent = this.status.dataset[state].replace('%count%', count);
        this.placeCard();
    }

    showResults(icons, state) {
        this.grid.removeAttribute('aria-busy');
        this.activeIndex = -1;
        this.grid.replaceChildren(...icons.map((icon, index) => this.optionElement(icon, index)));
        this.grid.scrollTop = 0;
        this.showStatus(state, icons.length);
        this.setActive(-1);
    }

    optionElement(icon, index) {
        const option = document.createElement('div');
        option.id = `${this.grid.id}-${index}`;
        option.className = 'iconstype-option';
        option.dataset.icon = icon.name;
        option.title = icon.name;
        option.setAttribute('role', 'option');
        option.setAttribute('aria-label', icon.name);
        option.setAttribute('aria-selected', 'false');
        option.toggleAttribute('aria-current', icon.name === this.committed);
        option.innerHTML = icon.svg;
        return option;
    }

    optionElements() {
        return Array.from(this.grid.children);
    }

    setActive(index) {
        const options = this.optionElements();
        options[this.activeIndex]?.setAttribute('aria-selected', 'false');
        this.activeIndex = index;
        const active = options[index];
        this.footer.textContent = active ? active.dataset.icon : this.status.textContent;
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
            this.choose(option.dataset.icon, option.innerHTML);
        }
    }

    onGridHover(event) {
        const option = event.target.closest('.iconstype-option');
        if (option) {
            this.setActive(this.optionElements().indexOf(option));
        }
    }

    choose(name, svg) {
        this.input.value = name;
        this.committed = name;
        this.previewController?.abort();
        this.debouncedPreview.cancel();
        this.showPreview(svg);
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
            this.showPreview(response.ok ? (await response.json()).svg : '');
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.showPreview('');
            }
        }
    }

    showPreview(svg) {
        this.preview.innerHTML = svg || '';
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
