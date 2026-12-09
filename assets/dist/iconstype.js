const ICON_PATTERN = /^[a-z0-9]+(?:-[a-z0-9]+)*:[a-z0-9]+(?:-[a-z0-9]+)*$/;
const SEARCH_DELAY = 250;
const connected = new WeakMap();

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

class IconSearch {
    constructor(element, options) {
        this.element = element;
        this.options = options;
        this.prefixes = (options.iconSets || '').split(',').filter(Boolean);
        this.input = element.querySelector('.iconstype-input');
        this.clearButton = element.querySelector('.iconstype-clear');
        this.trigger = element.querySelector('.iconstype-trigger');
        this.preview = element.querySelector('.iconstype-preview');
        this.card = element.querySelector('.iconstype-card');
        this.searchInput = element.querySelector('.iconstype-search');
        this.setSelect = element.querySelector('.iconstype-set');
        this.status = element.querySelector('.iconstype-status');
        this.grid = element.querySelector('.iconstype-grid');
        this.setsLoaded = false;
        this.searchController = null;
        this.previewController = null;
        this.debouncedSearch = debounce(() => this.search(), SEARCH_DELAY);
        this.debouncedPreview = debounce(() => this.refreshPreview(), SEARCH_DELAY);
        this.onOutsidePointer = (event) => this.closeIfOutside(event);
        this.listeners = [
            [this.trigger, 'click', () => this.toggle(true)],
            [this.input, 'click', () => this.open(false)],
            [this.input, 'input', () => this.onInputTyped()],
            [this.clearButton, 'click', () => this.clear()],
            [this.searchInput, 'input', () => this.debouncedSearch()],
            [this.searchInput, 'keydown', (event) => this.onSearchKeydown(event)],
            [this.setSelect, 'change', () => this.search()],
            [this.grid, 'click', (event) => this.onGridClick(event)],
            [this.grid, 'keydown', (event) => this.onGridKeydown(event)],
            [this.element, 'keydown', (event) => this.onEscape(event)],
            [this.element, 'focusout', (event) => this.closeIfFocusLeaves(event)],
        ];
    }

    connect() {
        this.listeners.forEach(([target, type, listener]) => target.addEventListener(type, listener));
        this.trigger.disabled = this.input.disabled || this.input.readOnly;
        this.refreshClearButton();
        this.refreshPreview();
    }

    disconnect() {
        this.close(false);
        this.listeners.forEach(([target, type, listener]) => target.removeEventListener(type, listener));
        this.debouncedSearch.cancel();
        this.debouncedPreview.cancel();
    }

    isOpen() {
        return !this.card.hidden;
    }

    toggle(focusSearch) {
        if (this.isOpen()) {
            this.close(false);
            return;
        }
        this.open(focusSearch);
    }

    open(focusSearch) {
        if (focusSearch) {
            requestAnimationFrame(() => this.searchInput.focus());
        }
        if (this.isOpen()) {
            return;
        }
        this.card.hidden = false;
        this.trigger.setAttribute('aria-expanded', 'true');
        document.addEventListener('pointerdown', this.onOutsidePointer);
        this.loadSetNames();
        this.prefillFromValue();
        this.search();
    }

    close(focusTrigger) {
        if (!this.isOpen()) {
            return;
        }
        this.card.hidden = true;
        this.trigger.setAttribute('aria-expanded', 'false');
        document.removeEventListener('pointerdown', this.onOutsidePointer);
        this.debouncedSearch.cancel();
        this.searchController?.abort();
        if (focusTrigger) {
            this.trigger.focus();
        }
    }

    closeIfOutside(event) {
        if (!this.element.contains(event.target)) {
            this.close(false);
        }
    }

    closeIfFocusLeaves(event) {
        if (event.relatedTarget && !this.element.contains(event.relatedTarget)) {
            this.close(false);
        }
    }

    onEscape(event) {
        if (event.key !== 'Escape' || !this.isOpen()) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        this.close(true);
    }

    prefillFromValue() {
        const [prefix, name] = this.input.value.trim().split(':');
        const knownPrefix = name && this.prefixes.includes(prefix);
        this.setSelect.value = knownPrefix ? prefix : (this.options.defaultIconSet || '');
        this.searchInput.value = knownPrefix ? name.replaceAll('-', ' ') : this.searchInput.value;
    }

    async loadSetNames() {
        if (this.setsLoaded || !this.prefixes.length) {
            return;
        }
        this.setsLoaded = true;
        const response = await fetch(urlWith(this.options.setsUrl, { prefixes: this.prefixes.join(',') })).catch(() => null);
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
        const query = this.searchInput.value.trim();
        if (!query) {
            this.showResults([], 'hint');
            return;
        }
        this.searchController = new AbortController();
        this.showStatus('loading');
        this.grid.setAttribute('aria-busy', 'true');
        try {
            const url = urlWith(this.options.searchUrl, { query, prefixes: this.selectedPrefixes().join(',') });
            const response = await fetch(url, { signal: this.searchController.signal, headers: { Accept: 'application/json' } });
            if (!response.ok) {
                throw new Error(`Icon search failed with status ${response.status}`);
            }
            const icons = await response.json();
            this.showResults(icons, icons.length ? null : 'empty');
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.showResults([], 'error');
            }
        }
    }

    showStatus(state) {
        this.status.textContent = state ? this.status.dataset[state] : '';
        this.status.hidden = !state;
        this.element.dataset.iconstypeState = state || 'results';
    }

    showResults(icons, state) {
        this.grid.removeAttribute('aria-busy');
        this.grid.replaceChildren(...icons.map((icon) => this.iconButton(icon)));
        this.showStatus(state);
    }

    iconButton(icon) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'iconstype-option';
        button.dataset.icon = icon.name;
        button.title = icon.name;
        button.setAttribute('aria-label', icon.name);
        button.setAttribute('aria-pressed', String(icon.name === this.input.value.trim()));
        button.innerHTML = icon.svg;
        return button;
    }

    onGridClick(event) {
        const button = event.target.closest('.iconstype-option');
        if (button) {
            this.choose(button.dataset.icon, button.innerHTML);
        }
    }

    choose(name, svg) {
        this.input.value = name;
        this.previewController?.abort();
        this.debouncedPreview.cancel();
        this.showPreview(svg);
        this.refreshClearButton();
        this.input.dispatchEvent(new Event('input', { bubbles: true }));
        this.input.dispatchEvent(new Event('change', { bubbles: true }));
        this.close(true);
    }

    clear() {
        this.input.value = '';
        this.showPreview('');
        this.refreshClearButton();
        this.input.dispatchEvent(new Event('input', { bubbles: true }));
        this.input.dispatchEvent(new Event('change', { bubbles: true }));
        this.input.focus();
    }

    onInputTyped() {
        this.refreshClearButton();
        this.debouncedPreview();
    }

    refreshClearButton() {
        this.clearButton.hidden = this.input.value.trim() === '' || this.input.disabled || this.input.readOnly;
    }

    async refreshPreview() {
        this.previewController?.abort();
        const icon = this.input.value.trim();
        if (!ICON_PATTERN.test(icon)) {
            this.showPreview('');
            return;
        }
        this.previewController = new AbortController();
        try {
            const response = await fetch(urlWith(this.options.svgUrl, { icon }), { signal: this.previewController.signal });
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

    onSearchKeydown(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            this.search();
            return;
        }
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            this.focusOption(0);
        }
    }

    onGridKeydown(event) {
        const options = Array.from(this.grid.querySelectorAll('.iconstype-option'));
        const current = options.indexOf(document.activeElement);
        const target = this.targetIndex(event.key, current, options.length);
        if (current === -1 || target === null) {
            return;
        }
        event.preventDefault();
        if (target < 0) {
            this.searchInput.focus();
            return;
        }
        this.focusOption(Math.min(target, options.length - 1));
    }

    targetIndex(key, current, count) {
        const columns = this.columnCount();
        const moves = {
            ArrowRight: current + 1,
            ArrowLeft: current - 1,
            ArrowDown: current + columns < count ? current + columns : current,
            ArrowUp: current - columns,
            Home: 0,
            End: count - 1,
        };
        return key in moves ? moves[key] : null;
    }

    columnCount() {
        const columns = getComputedStyle(this.grid).gridTemplateColumns.split(' ').filter(Boolean);
        return Math.max(1, columns.length);
    }

    focusOption(index) {
        this.grid.querySelectorAll('.iconstype-option')[index]?.focus();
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
