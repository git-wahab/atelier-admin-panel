import Alpine from 'alpinejs';

/**
 * Drag-to-reorder, shared by every screen that has it.
 *
 * Rows are rendered by the server, so a drag moves the DOM nodes and the order
 * is read back off them. There is no second copy of the list to fall out of
 * step with what is on screen.
 *
 * `moveTo` is the move itself and says whether anything moved; each screen
 * decides what follows — rebuilding hidden inputs at save time, or rewriting
 * the order fields as the rows go.
 */
const sortable = () => ({
    dragging: null,
    moved: false,

    start(event, item) {
        this.dragging = item;
        event.dataTransfer.effectAllowed = 'move';
    },

    moveTo(event, item) {
        event.preventDefault();

        if (! this.dragging || this.dragging === item) {
            return false;
        }

        // Between two lists is a change of grouping, not of order, and a drag
        // is not what says it.
        if (this.dragging.parentNode !== item.parentNode) {
            return false;
        }

        const items = Array.from(item.parentNode.children);

        if (items.indexOf(this.dragging) < items.indexOf(item)) {
            item.after(this.dragging);
        } else {
            item.before(this.dragging);
        }

        this.moved = true;

        return true;
    },

    end() {
        this.dragging = null;
    },

    /** Positions are read back off the list, so what is on screen is what saves. */
    renumber(list) {
        Array.from(list.children).forEach((item, index) => {
            const field = item.querySelector('input[data-position]');

            if (field) {
                field.value = index;
            }
        });
    },
});

/**
 * Clones a blank row from a <template> and substitutes the placeholders its
 * attributes carry. Cloning the parsed content rather than re-parsing its HTML
 * keeps a <tr> intact: a table row parsed outside a table loses its tags.
 *
 * @param {HTMLTemplateElement} template
 * @param {Object<string, string|number>} values placeholder to value
 */
const cloneRow = (template, values) => {
    const row = template.content.cloneNode(true);

    row.querySelectorAll('*').forEach((node) => {
        Array.from(node.attributes).forEach(({ name, value }) => {
            const filled = Object.entries(values).reduce(
                (carry, [placeholder, replacement]) => carry.replaceAll(placeholder, replacement),
                value,
            );

            if (filled !== value) {
                node.setAttribute(name, filled);
            }
        });
    });

    return row;
};

/**
 * Counts the rows ticked for removal, so a form can say what a save will take
 * away before it takes it. Rows hold their own tick; each reports a change
 * upwards, and the count starts from what the server rendered.
 *
 * @param {number} initial rows already ticked when the page loaded
 */
const removable = (initial = 0) => ({
    removals: initial,

    countRemoval(event) {
        this.removals += event.detail.on ? 1 : -1;
    },
});

/**
 * The products index: row selection for bulk actions, and drag-to-reorder.
 *
 * Both live in one component because both act on the same rows and the magic
 * properties ($refs, $el) only resolve on the component root — splitting them
 * into two objects would leave the inner one unable to reach the form it has
 * to submit.
 *
 * Rows are rendered by the server, so reordering moves the DOM nodes and reads
 * the order back off them at save time. There is no second copy of the list to
 * fall out of step with what is on screen.
 *
 * @param {Array<number>} ids every product id on this page, in rendered order
 */
window.productsScreen = (ids) => ({
    ...sortable(),
    ids,
    selected: [],

    get allSelected() {
        return this.ids.length > 0 && this.selected.length === this.ids.length;
    },

    toggleAll(checked) {
        this.selected = checked ? [...this.ids] : [];
    },

    startDrag(event, row) {
        this.start(event, row);
    },

    dragOver(event, row) {
        this.moveTo(event, row);
    },

    endDrag() {
        this.end();
    },

    /** Post the order as it now stands on screen. */
    saveOrder() {
        submitOrder(this.$refs.orderForm, this.$refs.rows, 'products[]');
    },
});

/**
 * Rebuilds a form's hidden order inputs from the rows on screen and posts it.
 *
 * @param {HTMLFormElement} form
 * @param {HTMLElement} rows the element whose children are the rows, in order
 * @param {string} field the name each hidden input posts under
 */
const submitOrder = (form, rows, field) => {
    form.querySelectorAll('input[data-order-id]').forEach((input) => input.remove());

    Array.from(rows.children).forEach((row) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = field;
        input.value = row.dataset.id;
        input.dataset.orderId = '1';
        form.appendChild(input);
    });

    form.submit();
};

/**
 * The product form's repeating size rows.
 *
 * Existing rows are rendered by the server, so their values and any validation
 * errors are already on the page; this only adds rows, by cloning the blank
 * template beside the table and substituting the row index into every
 * attribute that carries it.
 *
 * Cloning the template's parsed content rather than re-parsing its HTML keeps
 * the <tr> intact: a table row parsed outside a table loses its tags.
 *
 * @param {number} nextIndex the first unused row index
 */
window.variantRows = (nextIndex, removals = 0) => ({
    ...removable(removals),
    nextIndex,
    standardSizes: ['XS', 'S', 'M', 'L', 'XL'],

    add(size = '') {
        const row = cloneRow(this.$refs.blank, {
            __INDEX__: this.nextIndex++,
            __SIZE__: size,
        });

        this.$refs.rows.querySelector('[data-empty]')?.remove();
        this.$refs.rows.appendChild(row);
    },

    /** The normal case, in one click: every standard size not already listed. */
    generateStandard() {
        const present = Array.from(this.$refs.rows.querySelectorAll('input[data-size]'))
            .map((input) => input.value.trim().toUpperCase());

        this.standardSizes
            .filter((size) => ! present.includes(size))
            .forEach((size) => this.add(size));
    },
});

/**
 * Drag-to-sort for the product form's images.
 *
 * One component covers every role group on the screen; the shared core refuses
 * a drag between two groups, because moving an image from the gallery to the
 * hoodie slot is a change of role, not of order.
 *
 * The order fields are rewritten as the rows move, so they are both what saves
 * and what somebody without a mouse types into directly.
 */
window.imageSorter = (removals = 0) => ({
    ...sortable(),
    ...removable(removals),

    over(event, item) {
        if (this.moveTo(event, item)) {
            this.renumber(item.parentNode);
        }
    },
});

/**
 * The collections index: drag-to-reorder, posted as a run of ids.
 *
 * The ids are read off the rows at save time rather than held here: the rows
 * are what moved, so they are the only copy that cannot fall out of step.
 */
window.collectionsScreen = () => ({
    ...sortable(),

    over(event, row) {
        this.moveTo(event, row);
    },

    saveOrder() {
        submitOrder(this.$refs.orderForm, this.$refs.rows, 'collections[]');
    },
});

/**
 * A collection's members: the picker that adds one, and the drag that orders
 * them.
 *
 * The order written is the pivot's own, not the product's: a product sits in
 * several collections and holds a different place in each.
 *
 * The filter is seeded from the server rather than started empty: x-model
 * writes the component's value into the element when it initialises, so a term
 * the page came back carrying would otherwise be wiped on the way in.
 *
 * @param {Array<{id: number, label: string}>} available products not yet members
 * @param {number} nextIndex the first unused row index
 * @param {number} removals rows already ticked for removal
 * @param {string} filter the search term the page was rendered with
 */
window.collectionMembers = (available, nextIndex, removals = 0, filter = '') => ({
    ...sortable(),
    ...removable(removals),
    available,
    nextIndex,
    filter,
    chosen: '',

    get matches() {
        const term = this.filter.trim().toLowerCase();

        return term === ''
            ? this.available
            : this.available.filter((product) => product.label.toLowerCase().includes(term));
    },

    over(event, item) {
        if (this.moveTo(event, item)) {
            this.renumber(item.parentNode);
        }
    },

    add() {
        const product = this.available.find((candidate) => String(candidate.id) === String(this.chosen));

        if (! product) {
            return;
        }

        const row = cloneRow(this.$refs.blank, {
            __INDEX__: this.nextIndex++,
            __ID__: product.id,
        });

        row.querySelectorAll('[data-name]').forEach((node) => {
            node.textContent = product.label;
        });

        this.$refs.rows.querySelector('[data-empty]')?.remove();
        this.$refs.rows.appendChild(row);
        this.renumber(this.$refs.rows);

        // Offered once: the pivot's own key will not hold a product twice.
        this.available = this.available.filter((candidate) => candidate.id !== product.id);
        this.chosen = '';
    },
});

/**
 * The FAQ screen's repeating rows: drag to reorder, edit in place, add and
 * remove, all in one form.
 *
 * The homepage shows the first four, so where a row sits is editorial rather
 * than cosmetic. `homepageCount` is what the screen draws its line after; it
 * comes from the server so the number lives in one place.
 *
 * @param {number} nextIndex the first unused row index
 * @param {number} removals rows already ticked when the page loaded
 * @param {number} homepageCount how many of the top rows the homepage shows
 */
window.faqRows = (nextIndex, removals = 0, homepageCount = 4) => ({
    ...sortable(),
    ...removable(removals),
    nextIndex,
    homepageCount,

    featured: [],

    /*
     * No renumbering: these rows carry no position field. They post in the
     * order they sit in and the server counts them off, so moving the node is
     * the whole of moving the row.
     */
    over(event, item) {
        if (this.moveTo(event, item)) {
            this.refresh();
        }
    },

    /**
     * The same move, without a mouse.
     *
     * The other reorderable screens pair the drag with a typed position field;
     * these rows deliberately have none, so the keyboard path moves the row
     * itself rather than a number describing it. That keeps the rendered order
     * the only copy of the order, which is the point of having no field.
     *
     * @param {HTMLElement} button the control that was pressed
     * @param {number} delta -1 to move the row up, 1 to move it down
     */
    move(button, delta) {
        const item = button.closest('li');
        const sibling = delta < 0 ? item.previousElementSibling : item.nextElementSibling;

        if (! sibling || sibling.hasAttribute('data-empty')) {
            return;
        }

        if (delta < 0) {
            sibling.before(item);
        } else {
            sibling.after(item);
        }

        this.refresh();

        // Moving a node in the DOM drops focus, which would leave somebody
        // pressing the key repeatedly back at the top of the page.
        this.$nextTick(() => button.focus());
    },

    /**
     * Which questions the homepage would show if this were saved now.
     *
     * Read off the rows rather than tracked alongside them: the rows are what
     * moved, and the homepage takes the first few that are switched on — which
     * is not the same as the first few on screen the moment one is turned off.
     */
    refresh() {
        const ticked = (row, field) =>
            row.querySelector(`input[name$="[${field}]"][type="checkbox"]`)?.checked ?? false;

        this.featured = Array.from(this.$refs.rows.children)
            .filter((row) => ! row.hasAttribute('data-empty'))
            .filter((row) => ticked(row, 'is_active') && ! ticked(row, 'remove'))
            .slice(0, this.homepageCount)
            .map((row) => row.querySelector('input[type="text"]')?.value.trim() || 'An unnamed question');
    },

    add() {
        const row = cloneRow(this.$refs.blank, { __INDEX__: this.nextIndex++ });

        this.$refs.rows.querySelector('[data-empty]')?.remove();
        this.$refs.rows.appendChild(row);

        // Straight into the question: adding a row is the start of typing one.
        this.$nextTick(() => {
            this.$refs.rows.lastElementChild?.querySelector('input[type="text"]')?.focus();
            this.refresh();
        });
    },
});

/*
 * Alpine is started last, and every component above is defined before it:
 * a function registered after this line is already too late, and its
 * x-data reads as an undefined reference on the page that needs it.
 */
window.Alpine = Alpine;
Alpine.start();
