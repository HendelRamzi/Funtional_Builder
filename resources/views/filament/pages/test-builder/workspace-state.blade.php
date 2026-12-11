{
    mode: 'focused',
    query: '',
    sections: [],
    sectionKey: null,
    sectionOnly: false,
    equipmentKey: null,
    rubricKey: null,
    editingEquipment: false,
    root: null,
    observer: null,
    frame: null,

    get section() { return this.sections.find(section => section.key === this.sectionKey); },
    get equipment() { return this.section?.equipment.find(item => item.key === this.equipmentKey); },
    get filteredSections() {
        const query = this.query.trim().toLowerCase();
        if (!query) return this.sections;
        return this.sections
            .map(section => ({ ...section, equipment: section.equipment.filter(item => (item.tag + ' ' + item.description).toLowerCase().includes(query)) }))
            .filter(section => section.equipment.length);
    },

    init() {
        this.$watch('query', () => this.updateVisibility());
        this.$nextTick(() => {
            this.root = this.$refs.structure;
            this.observer = new MutationObserver(() => {
                if (this.frame !== null) return;
                this.frame = requestAnimationFrame(() => { this.frame = null; this.sync(); });
            });
            this.observer.observe(this.root, {
                childList: true, subtree: true, characterData: true, attributes: true,
                attributeFilter: ['data-tag', 'data-description', 'data-comments-open', 'data-comments-resolved', 'data-revision'],
            });
            this.sync();
        });
    },

    destroy() {
        this.observer?.disconnect();
        if (this.frame !== null) cancelAnimationFrame(this.frame);
    },

    rows(component, kind) {
        return component?.querySelectorAll(':scope > .fi-fo-' + kind + '-items > .fi-fo-' + kind + '-item') ?? [];
    },

    key(row, fallback) {
        return row.getAttribute('wire:key') || fallback;
    },

    sync() {
        const previousSection = this.section;
        const previousEquipment = this.equipment;
        const sections = [];
        const builder = this.root.querySelector('.fi-fo-builder');
        builder?.closest('.fi-fo-field')?.setAttribute('data-workspace-structure-field', '');

        for (const [index, sectionRow] of Array.from(this.rows(builder, 'builder')).entries()) {
            const list = sectionRow.querySelector('[data-document-equipment-list]');
            if (!list) continue;
            const key = this.key(sectionRow, list.dataset.documentEquipmentList + ':' + index);
            sectionRow.dataset.workspaceSection = key;
            const section = {
                key, label: list.dataset.documentFamilyLabel, equipment: [],
                canAddEquipment: Boolean(list.querySelector(':scope > .fi-fo-repeater-add button:not(:disabled)')),
            };
            for (const row of this.rows(list, 'repeater')) {
                const marker = row.querySelector(':scope > .fi-fo-repeater-item-header [data-document-equipment]');
                if (!marker) continue;
                const data = marker.dataset;
                row.dataset.workspaceEquipment = data.documentEquipment;
                row.id = 'document-equipment-' + data.documentEquipment;
                for (const input of row.querySelectorAll('input[id$=".tag"], input[id$=".description"]')) {
                    const field = input.closest('.fi-sc-component');
                    if (field) field.dataset.workspaceIdentityField = '';
                }

                const rubrics = [];
                const rubricBuilder = row.querySelector('.fi-fo-builder');
                if (rubricBuilder) {
                    rubricBuilder.dataset.workspaceRubrics = '';
                    const picker = rubricBuilder.querySelector(':scope > .fi-fo-builder-block-picker');
                    const trigger = picker?.querySelector('.fi-dropdown-trigger button');
                    if (trigger && !picker.querySelector('.fi-dropdown-panel')) {
                        trigger.disabled = true;
                        trigger.title = 'Toutes les rubriques disponibles sont déjà ajoutées.';
                    }
                }
                for (const [position, rubricRow] of Array.from(this.rows(rubricBuilder, 'builder')).entries()) {
                    const rubricKey = this.key(rubricRow, data.documentEquipment + ':' + position);
                    rubricRow.dataset.workspaceRubric = rubricKey;
                    const label = rubricRow.querySelector(':scope > .fi-fo-builder-item-header .fi-fo-builder-item-header-label');
                    const change = label?.querySelector('[data-revision]')?.dataset.revision
                        || rubricRow.querySelector('.fi-fo-builder-item-preview [data-revision]')?.dataset.revision;
                    const changeLabel = ({ added: 'Ajoutée', modified: 'Modifiée', deleted: 'Supprimée' })[change];
                    rubrics.push({ key: rubricKey, label: label?.textContent.trim() || 'Rubrique', changeLabel });
                }
                section.equipment.push({
                    key: data.documentEquipment, tag: data.tag, description: data.description,
                    open: Number(data.commentsOpen || 0), resolved: Number(data.commentsResolved || 0),
                    deleted: Boolean(marker.querySelector('[data-revision=deleted]')), rubrics,
                });
            }
            sections.push(section);
        }
        const addedSection = this.sections.length && sections.find(section => !this.sections.some(old => old.key === section.key));
        this.sections = sections;

        if (this.mode === 'focused' && addedSection) {
            this.sectionKey = addedSection.key;
            this.sectionOnly = false;
        }
        this.sectionKey = this.section?.key ?? sections[0]?.key ?? null;
        const items = this.section?.equipment ?? [];
        const addedEquipment = this.mode === 'focused' && previousSection?.key === this.sectionKey
            && items.find(item => !previousSection.equipment.some(old => old.key === item.key));
        if (addedEquipment) this.sectionOnly = false;
        this.equipmentKey = this.sectionOnly ? null : (addedEquipment?.key ?? this.equipment?.key ?? items[0]?.key ?? null);
        if (previousEquipment?.key !== this.equipmentKey) this.editingEquipment = Boolean(addedEquipment && !addedEquipment.tag);
        const rubrics = this.equipment?.rubrics ?? [];
        const addedRubric = this.mode === 'focused' && previousEquipment?.key === this.equipmentKey
            && rubrics.find(item => !previousEquipment.rubrics.some(old => old.key === item.key));
        this.rubricKey = addedRubric?.key ?? rubrics.find(item => item.key === this.rubricKey)?.key ?? rubrics[0]?.key ?? null;
        this.updateVisibility();
    },

    updateVisibility() {
        if (!this.root) return;
        const searching = Boolean(this.query.trim());
        const visibleSections = new Set(this.filteredSections.map(section => section.key));
        const visibleEquipment = new Set(this.filteredSections.flatMap(section => section.equipment.map(item => item.key)));
        for (const row of this.root.querySelectorAll('[data-workspace-section]')) {
            row.toggleAttribute('data-workspace-hidden', this.mode === 'focused'
                ? row.dataset.workspaceSection !== this.sectionKey
                : searching && !visibleSections.has(row.dataset.workspaceSection));
        }
        for (const row of this.root.querySelectorAll('[data-workspace-equipment]')) {
            row.toggleAttribute('data-workspace-hidden', this.mode === 'focused'
                ? row.dataset.workspaceEquipment !== this.equipmentKey
                : searching && !visibleEquipment.has(row.dataset.workspaceEquipment));
        }
        for (const row of this.root.querySelectorAll('[data-workspace-rubric]')) {
            row.toggleAttribute('data-workspace-hidden', this.mode === 'focused' && row.dataset.workspaceRubric !== this.rubricKey);
        }
    },

    showMode(mode) {
        this.mode = mode;
        this.editingEquipment = false;
        this.updateVisibility();
        if (mode === 'focused') this.expandSelection();
    },

    selectSection(key) {
        if (this.$wire.commentTarget) this.$wire.closeComments();
        this.sectionKey = key;
        this.sectionOnly = true;
        this.equipmentKey = null;
        this.rubricKey = null;
        this.showMode('focused');
        this.$dispatch('close-modal', { id: 'document-index-mobile' });
    },

    selectEquipment(section, equipment, openingComments = false) {
        if (this.equipmentKey !== equipment) {
            this.rubricKey = null;
            this.editingEquipment = false;
            if (this.$wire.commentTarget && !openingComments) this.$wire.closeComments();
        }
        this.sectionKey = section;
        this.sectionOnly = false;
        this.equipmentKey = equipment;
        this.rubricKey ??= this.equipment?.rubrics[0]?.key ?? null;
        this.updateVisibility();
        this.expandSelection();
        this.$dispatch('close-modal', { id: 'document-index-mobile' });
        this.$nextTick(() => requestAnimationFrame(() => {
            const target = this.mode === 'focused' ? this.$refs.editorHeading : this.row('equipment', equipment);
            target?.setAttribute('tabindex', '-1');
            target?.focus({ preventScroll: true });
            target?.scrollIntoView({ block: 'start' });
        }));
    },

    selectRubric(key) {
        if (key !== this.rubricKey && this.$wire.commentTarget?.rubric) this.$wire.closeComments();
        this.rubricKey = key;
        this.updateVisibility();
        this.expandSelection();
    },

    adjacentEquipment(offset) {
        const items = this.filteredSections.flatMap(section => section.equipment.map(item => ({
            section: section.key, key: item.key,
        })));
        const current = items.findIndex(item => item.key === this.equipmentKey);
        return current < 0 ? null : items[current + offset];
    },

    stepEquipment(offset) {
        const item = this.adjacentEquipment(offset);
        if (item) this.selectEquipment(item.section, item.key);
    },

    editEquipment() {
        this.editingEquipment = !this.editingEquipment;
        if (this.editingEquipment) {
            this.expandSelection();
            this.$nextTick(() => this.row('equipment', this.equipmentKey)?.querySelector('input[id$=".tag"]')?.focus());
        }
    },

    addEquipment(key) {
        this.selectSection(key);
        this.$nextTick(() => this.row('section', key)?.querySelector('[data-document-equipment-list] > .fi-fo-repeater-add button')?.click());
    },

    manageSections() {
        this.query = '';
        this.showMode('document');
        this.$dispatch('close-modal', { id: 'document-index-mobile' });
    },

    row(kind, key) {
        return key === null ? null : this.root?.querySelector('[data-workspace-' + kind + '=' + CSS.escape(key) + ']');
    },

    expandSelection() {
        this.row('section', this.sectionKey)?.dispatchEvent(new CustomEvent('expand'));
        this.row('equipment', this.equipmentKey)?.dispatchEvent(new CustomEvent('expand'));
        this.row('rubric', this.rubricKey)?.dispatchEvent(new CustomEvent('expand'));
    },

    showValidationErrors() {
        this.query = '';
        this.showMode('document');
        for (const row of this.root?.querySelectorAll('.fi-fo-builder-item, .fi-fo-repeater-item') ?? []) {
            row.dispatchEvent(new CustomEvent('expand'));
        }
    },
}
