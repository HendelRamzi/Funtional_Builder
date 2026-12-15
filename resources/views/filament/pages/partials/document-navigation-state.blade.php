{
    query: '',
    items: [],
    activeKey: null,
    observer: null,
    intersection: null,
    frame: null,
    highlightTimer: null,
    root: null,
    get matchingItems() {
        const query = this.query.trim().toLowerCase();
        return this.items.filter(item => !query || item.tag.toLowerCase().includes(query));
    },
    get groups() {
        const groups = new Map();
        for (const item of this.matchingItems) {
            if (!groups.has(item.sectionCode)) groups.set(item.sectionCode, { key: item.sectionCode, label: item.sectionLabel, items: [] });
            groups.get(item.sectionCode).items.push(item);
        }
        return Array.from(groups.values());
    },
    init() {
        this.$watch('query', () => { if (this.root) this.filter(); });
        // Les références des enfants Alpine sont disponibles après leur initialisation.
        this.$nextTick(() => {
            this.root = this.$refs.structure;
            this.observer = new MutationObserver(() => this.schedule());
            this.observer.observe(this.root, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-tag', 'data-description', 'data-comments-open', 'data-comments-resolved'] });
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
            return { key, tag: marker.dataset.tag || '', description: marker.dataset.description || '', sectionCode: list.dataset.documentEquipmentList, sectionLabel: list.dataset.documentSectionLabel, openComments: Number(marker.dataset.commentsOpen || 0), resolvedComments: Number(marker.dataset.commentsResolved || 0) };
        }).filter(Boolean);
        this.filter();
        this.observeVisible();
    },
    card(key) { return this.root.querySelector('#' + CSS.escape('document-equipment-' + key)); },
    filter() {
        const matches = new Set(this.matchingItems.map(item => item.key));
        for (const item of this.items) {
            this.card(item.key)?.toggleAttribute('data-navigation-hidden', !matches.has(item.key));
        }
        for (const list of this.root.querySelectorAll('[data-document-equipment-list]')) {
            const section = list.closest('li.fi-fo-builder-item');
            const hasMatches = this.matchingItems.some(item => item.sectionCode === list.dataset.documentEquipmentList);
            section?.toggleAttribute('data-navigation-hidden', Boolean(this.query.trim()) && !hasMatches);
        }
        if (!matches.has(this.activeKey)) this.activeKey = null;
    },
    navigate(key) {
        const card = this.card(key);
        if (!card) return;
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
        this.intersection = new IntersectionObserver(entries => {
            const visible = entries.filter(entry => entry.isIntersecting && !entry.target.hasAttribute('data-navigation-hidden'))
                .sort((left, right) => left.boundingClientRect.top - right.boundingClientRect.top);
            if (visible.length) this.activeKey = visible[0].target.id.replace('document-equipment-', '');
        }, { rootMargin: '-100px 0px -55% 0px', threshold: 0 });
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
