{
    query: '',
    changesOnly: false,
    collapsedGroups: [],
    items: [],
    activeKey: null,
    observer: null,
    intersection: null,
    frame: null,
    highlightTimer: null,
    root: null,
    searchText(value) {
        return (value || '').normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
    },
    get searchItems() {
        const query = this.searchText(this.query.trim());
        return this.items.filter(item => !query || this.searchText(item.tag + ' ' + (item.description || '')).includes(query));
    },
    get matchingItems() {
        return this.searchItems.filter(item => !this.changesOnly || item.status);
    },
    get activeItem() {
        return this.items.find(item => item.key === this.activeKey);
    },
    get activePosition() {
        return this.matchingItems.findIndex(item => item.key === this.activeKey);
    },
    get groups() {
        const groups = new Map();
        for (const item of this.matchingItems) {
            if (!groups.has(item.sectionCode)) groups.set(item.sectionCode, { key: item.sectionCode, label: item.sectionLabel, items: [] });
            groups.get(item.sectionCode).items.push(item);
        }
        return Array.from(groups.values());
    },
    toggleGroup(key) {
        this.collapsedGroups = this.collapsedGroups.includes(key)
            ? this.collapsedGroups.filter(group => group !== key)
            : [...this.collapsedGroups, key];
    },
    isGroupOpen(key) {
        return !this.collapsedGroups.includes(key);
    },
    adjacentItem(direction) {
        const position = this.activePosition;
        return this.matchingItems[position + direction];
    },
    move(direction, panel) {
        const item = this.adjacentItem(direction);
        if (!item) return;
        this.navigate(item.key);
        this.revealIndexItem(panel, item.key);
    },
    locate(panel) {
        const item = this.activeItem;
        if (!item) return;
        if (!this.searchItems.some(match => match.key === item.key)) this.query = '';
        if (!item.status) this.changesOnly = false;
        this.collapsedGroups = this.collapsedGroups.filter(group => group !== item.sectionCode);
        this.revealIndexItem(panel, item.key, true);
    },
    revealIndexItem(panel, key, focus = false) {
        this.$nextTick(() => {
            const list = panel.querySelector('.document-index-list');
            const target = list?.querySelector('[data-index-key=' + CSS.escape(key) + ']');
            if (!target) return;
            const offset = target.getBoundingClientRect().top - list.getBoundingClientRect().top;
            if (offset < 0 || offset + target.offsetHeight > list.clientHeight) {
                list.scrollTop += offset - (list.clientHeight - target.offsetHeight) / 2;
            }
            if (focus) target.focus({ preventScroll: true });
        });
    },
    init() {
        this.$watch('query', () => {
            if (this.query.trim()) this.collapsedGroups = [];
            if (this.root) this.filter();
        });
        // Les références des enfants Alpine sont disponibles après leur initialisation.
        this.$nextTick(() => {
            this.root = this.$refs.structure;
            this.observer = new MutationObserver(() => this.schedule());
            this.observer.observe(this.root, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-tag', 'data-description', 'data-comments-open', 'data-comments-resolved', 'data-navigation-status', 'data-revision'] });
            this.sync();
        });
    },
    schedule() {
        if (this.frame !== null) return;
        this.frame = requestAnimationFrame(() => { this.frame = null; this.sync(); });
    },
    sync() {
        // Seuls les marqueurs des équipements sont lus ; les listes internes restent indépendantes.
        this.items = Array.from(this.root.querySelectorAll('[data-document-equipment]')).map(marker => {
            const list = marker.closest('[data-document-equipment-list]');
            const card = marker.closest('li.fi-fo-repeater-item');
            if (!list || !card) return null;
            const key = marker.dataset.documentEquipment;
            card.id = 'document-equipment-' + key;
            card.classList.add('document-equipment-target');
            const status = marker.dataset.navigationStatus || (card.querySelector('[data-revision]') ? 'modified' : '');
            return { key, status, tag: marker.dataset.tag || '', description: marker.dataset.description || '', sectionCode: list.dataset.documentEquipmentList, sectionLabel: list.dataset.documentSectionLabel, openComments: Number(marker.dataset.commentsOpen || 0), resolvedComments: Number(marker.dataset.commentsResolved || 0) };
        }).filter(Boolean);
        if (!this.activeItem) this.activeKey = null;
        this.filter();
        this.observeVisible();
    },
    card(key) { return this.root.querySelector('#' + CSS.escape('document-equipment-' + key)); },
    filter() {
        const matches = new Set(this.searchItems.map(item => item.key));
        const sections = new Set(this.searchItems.map(item => item.sectionCode));
        for (const item of this.items) {
            this.card(item.key)?.toggleAttribute('data-navigation-hidden', !matches.has(item.key));
        }
        for (const list of this.root.querySelectorAll('[data-document-equipment-list]')) {
            const section = list.closest('li.fi-fo-builder-item');
            section?.toggleAttribute('data-navigation-hidden', Boolean(this.query.trim()) && !sections.has(list.dataset.documentEquipmentList));
        }
    },
    navigate(key) {
        const card = this.card(key);
        if (!card) return;
        const sectionCode = this.items.find(item => item.key === key)?.sectionCode;
        this.collapsedGroups = this.collapsedGroups.filter(group => group !== sectionCode);
        // Les événements natifs ouvrent uniquement la carte et ses sections parentes.
        for (let element = card; element && element !== this.root; element = element.parentElement) {
            if (element.matches('li.fi-fo-repeater-item, li.fi-fo-builder-item')) {
                element.dispatchEvent(new CustomEvent('expand'));
            }
        }
        this.activeKey = key;
        this.$dispatch('close-modal', { id: 'document-index-mobile' });
        this.$nextTick(() => requestAnimationFrame(() => {
            card.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth', block: 'start' });
            card.setAttribute('tabindex', '-1');
            card.focus({ preventScroll: true });
            for (const target of this.root.querySelectorAll('.document-equipment-highlight')) target.classList.remove('document-equipment-highlight');
            card.classList.add('document-equipment-highlight');
            clearTimeout(this.highlightTimer);
            this.highlightTimer = setTimeout(() => card.classList.remove('document-equipment-highlight'), 1800);
        }));
    },
    focusValidationIssue({ equipment, target, modal }) {
        this.query = '';
        this.filter();
        const card = this.card(equipment);
        const openParents = (element) => {
            for (let parent = element; parent; parent = parent.parentElement) {
                if (parent.matches('li.fi-fo-repeater-item, li.fi-fo-builder-item, .fi-section')) {
                    parent.dispatchEvent(new CustomEvent('expand'));
                }
            }
        };
        openParents(card);
        const selector = target ? '[data-document-validation-field=' + CSS.escape(target) + ']' : null;
        let attempts = 0;
        const focus = () => {
            const scope = modal ? document.querySelector('.fi-modal-open') : card;
            const wrapper = selector ? scope?.querySelector(selector) : scope;
            openParents(wrapper);
            const field = wrapper?.querySelector('input:not([type=hidden]), textarea, select, [role=combobox]')
                ?? wrapper?.querySelector('.fi-modal-heading');
            if (field && field.getClientRects().length) {
                field.setAttribute('tabindex', field.getAttribute('tabindex') ?? '0');
                field.focus();
                field.scrollIntoView({ block: 'center' });
            } else if (++attempts < 30) {
                requestAnimationFrame(focus);
            } else if (!modal) {
                this.navigate(equipment);
            }
        };
        this.$nextTick(() => requestAnimationFrame(focus));
    },
    observeVisible() {
        this.intersection?.disconnect();
        const visible = new Set();
        this.intersection = new IntersectionObserver(entries => {
            for (const entry of entries) {
                if (entry.isIntersecting) visible.add(entry.target);
                else visible.delete(entry.target);
            }
            let top = null;
            let topOffset = Infinity;
            for (const card of visible) {
                if (card.hasAttribute('data-navigation-hidden')) continue;
                const offset = card.getBoundingClientRect().top;
                if (offset >= topOffset) continue;
                top = card;
                topOffset = offset;
            }
            if (top) this.activeKey = top.id.replace('document-equipment-', '');
        }, { rootMargin: '-100px 0px 0px 0px', threshold: 0 });
        for (const item of this.items) {
            const card = this.card(item.key);
            if (card) this.intersection.observe(card);
        }
    },
    destroy() {
        this.observer?.disconnect();
        this.intersection?.disconnect();
        if (this.frame !== null) cancelAnimationFrame(this.frame);
        clearTimeout(this.highlightTimer);
    }
}
