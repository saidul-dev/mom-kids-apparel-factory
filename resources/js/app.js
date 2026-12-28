import './bootstrap';
import { compressImage } from './image-compress';
import { registerInstallApp } from './install-app';

import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import Chart from 'chart.js/auto';
import JsBarcode from 'jsbarcode';
import 'trix';

Alpine.plugin(collapse);
registerInstallApp(Alpine);

Alpine.store('sidebar', {
    collapsed: localStorage.getItem('sidebar-collapsed') === '1',
    toggle() {
        this.collapsed = !this.collapsed;
        localStorage.setItem('sidebar-collapsed', this.collapsed ? '1' : '0');
    },
    expand() {
        this.collapsed = false;
        localStorage.setItem('sidebar-collapsed', '0');
    },
});

Alpine.data('barcodeForm', (products, companyName, selected = null) => ({
    products,
    companyName,
    productId: selected ? String(selected) : '',
    format: 'roll',
    quantity: 1,
    submitted: false,

    get product() {
        return this.products.find((p) => p.id == this.productId) || null;
    },

    submit() {
        if (!this.productId) {
            return;
        }
        if (!this.quantity || this.quantity < 1) {
            this.quantity = 1;
        }
        this.submitted = true;

        this.$nextTick(() => {
            this.$root.querySelectorAll('.label svg').forEach((el) => this.renderBarcode(el));
        });
    },

    renderBarcode(el) {
        if (!this.product) {
            return;
        }
        JsBarcode(el, this.product.value, {
            format: 'CODE128',
            // The lot no is printed in large type under the bars instead.
            displayValue: false,
            height: 40,
            margin: 4,
        });
    },
}));

Alpine.data('productForm', (initial) => ({
    ...initial,
    // { [attributeId]: { [valueId]: label } } — selected values per attribute
    selected: window.__selectedValues || {},
    // Existing variants (edit mode) injected from the server, if any
    variants: window.__existingVariants || [],

    init() {
        // A re-shown form (validation error) keeps what was typed; otherwise
        // the quantity starts at the item's balance at the chosen Site.
        if (this.stockQty === null || this.stockQty === undefined) {
            this.stockQty = this.balanceOf(null);
        }
        this.fillVariantStock();
        this.$watch('stockSiteId', () => {
            this.stockQty = this.balanceOf(null);
            this.fillVariantStock();
        });
    },

    // On-hand quantity at the selected Site, as a string for the inputs —
    // '' for an item that has never been stocked there (and on create).
    balanceOf(variantId) {
        const site = (this.stockBalances || {})[this.stockSiteId];
        if (!site) return '';
        const qty = variantId ? site.variants?.[variantId] : site.product;
        return qty === undefined || qty === null ? '' : String(qty);
    },

    fillVariantStock() {
        this.variants.forEach((v) => {
            if (!v.id) return;
            v.stock_quantity = this.balanceOf(v.id);
            v.stock_original = v.stock_quantity;
        });
    },

    toggleValue(attrId, valueId, label, checked) {
        this.selected[attrId] = this.selected[attrId] || {};
        if (checked) {
            this.selected[attrId][valueId] = label;
        } else {
            delete this.selected[attrId][valueId];
            if (Object.keys(this.selected[attrId]).length === 0) delete this.selected[attrId];
        }
    },

    generateVariants() {
        const attrIds = Object.keys(this.selected);
        if (attrIds.length === 0) { this.variants = []; return; }

        // Cartesian product of selected values across attributes.
        let combos = [{ values: {}, labels: [] }];
        attrIds.forEach((attrId) => {
            const next = [];
            Object.entries(this.selected[attrId]).forEach(([valueId, label]) => {
                combos.forEach((combo) => {
                    next.push({
                        values: { ...combo.values, [attrId]: Number(valueId) },
                        labels: [...combo.labels, label],
                    });
                });
            });
            combos = next;
        });

        // Merge: keep existing rows whose value-combo matches; add new ones.
        const keyOf = (values) => Object.keys(values).sort().map((k) => k + ':' + values[k]).join('|');
        const existingByKey = {};
        this.variants.forEach((v) => { existingByKey[keyOf(v.values)] = v; });

        this.variants = combos.map((combo) => {
            const key = keyOf(combo.values);
            if (existingByKey[key]) return existingByKey[key];
            return {
                key,
                id: null,
                label: combo.labels.join(' / '),
                values: combo.values,
                sku: '',
                barcode: '',
                selling_price: this.$root.querySelector('#selling_price')?.value || '',
                estimated_cost: '',
                stock_quantity: '',
                stock_original: '',
                status: true,
            };
        });
    },
}));

// New Cutting: pick the item, enter pieces per size (adding sizes it
// doesn't have yet), and the fabric used with an optional photo each.
Alpine.data('cuttingForm', (initial) => ({
    products: initial.products || [],
    sizeValues: initial.sizeValues || [],
    fabricOptions: initial.fabricOptions || [],
    product: null,
    sizes: [],
    fabrics: [],
    nextKey: 1,

    init() {
        if (initial.productId) this.pickProduct(initial.productId);
        this.addFabric();
    },

    pickProduct(id) {
        this.product = this.products.find((p) => String(p.id) === String(id)) || null;
        if (!this.product) {
            this.sizes = [];
            return;
        }
        this.sizes = this.product.has_variants
            ? this.product.sizes.map((s) => ({ ...s, key: 'v' + s.variant_id, pcs: '', isNew: false }))
            : [{ key: 'std', variant_id: null, size_value_id: null, label: this.product.can_add_sizes && this.sizeValues.length ? 'No size' : 'All pieces', pcs: '', isNew: false }];
    },

    get missingSizes() {
        const taken = new Set(this.sizes.map((s) => s.size_value_id).filter(Boolean));
        return this.sizeValues.filter((v) => !taken.has(v.id));
    },

    addSize(value) {
        // Once an item without sizes gets a real size, every piece needs one:
        // the "No size" row goes.
        this.sizes = this.sizes.filter((s) => s.key !== 'std');
        this.sizes.push({ key: 's' + value.id, variant_id: null, size_value_id: value.id, label: value.value, pcs: '', isNew: true });
        const order = new Map(this.sizeValues.map((v, i) => [v.id, i]));
        this.sizes.sort((a, b) => (order.get(a.size_value_id) ?? -1) - (order.get(b.size_value_id) ?? -1));
    },

    removeSize(i) {
        this.sizes.splice(i, 1);
    },

    get totalPcs() {
        return this.sizes.reduce((sum, s) => sum + (parseInt(s.pcs, 10) || 0), 0);
    },

    get cutSizes() {
        return this.sizes.filter((s) => (parseInt(s.pcs, 10) || 0) > 0).length;
    },

    addFabric() {
        this.fabrics.push({ key: this.nextKey++, item: '', quantity: '', preview: null });
    },

    removeFabric(i) {
        this.fabrics.splice(i, 1);
    },

    optionFor(f) {
        return this.fabricOptions.find((o) => o.id === f.item) || null;
    },

    setPhoto(f, event) {
        const file = event.target.files[0];
        f.preview = file ? URL.createObjectURL(file) : null;
    },

    get ready() {
        return this.product && this.totalPcs > 0
            && this.fabrics.length > 0
            && this.fabrics.every((f) => f.item && Number(f.quantity) > 0);
    },
}));

// Costing of one size: rows of name + amount per piece. A name from the
// list, or "Other" with a typed name.
Alpine.data('costingForm', (initial) => ({
    names: initial.names || [],
    pcs: Number(initial.pcs) || 0,
    price: initial.price ?? '',
    lines: [],
    nextKey: 1,

    init() {
        const rows = initial.lines && initial.lines.length ? initial.lines : this.names.slice(0, 1).map((n) => ({ name: n, amount: '' }));
        rows.forEach((r) => this.addLine(r.name, r.amount));
    },

    addLine(name = '', amount = '') {
        const known = this.names.includes(name);
        this.lines.push({ key: this.nextKey++, choice: known || !name ? name : '__other', other: known ? '' : name, amount });
    },

    removeLine(i) {
        this.lines.splice(i, 1);
    },

    nameOf(line) {
        return line.choice === '__other' ? line.other : line.choice;
    },

    get perPiece() {
        return this.lines.reduce((sum, l) => sum + (Number(l.amount) || 0), 0);
    },

    get margin() {
        return (Number(this.price) || 0) - this.perPiece;
    },

    money(v) {
        return (Math.round(v * 100) / 100).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    },
}));

Alpine.data('productGallery', (initial) => ({
    existing: initial.existing || [],
    newFiles: [],
    removeIds: [],

    // Re-opening a file input replaces its selection, so append to our list
    // and rebuild the input's FileList from it — photos can be added in
    // several batches and everything previewed still submits.
    // Each photo is shrunk to 100KB as it is added; Save waits for any still
    // being shrunk (see image-compress.js).
    addFiles(fileList) {
        const input = this.$refs.galleryInput;
        const job = Promise.all(Array.from(fileList).map(async (original) => {
            let file = original;
            try {
                file = await compressImage(original, Number(input.dataset.compress) || 100);
            } catch (e) {
                console.error('Image compression failed', e);
            }
            this.newFiles.push({ file, url: URL.createObjectURL(file) });
        })).then(() => this.syncInput());
        input.dispatchEvent(new CustomEvent('compress-pending', { bubbles: true, detail: job }));
    },

    syncInput() {
        const transfer = new DataTransfer();
        this.newFiles.forEach((item) => transfer.items.add(item.file));
        this.$refs.galleryInput.files = transfer.files;
    },

    removeExisting(id) {
        this.removeIds.push(id);
        this.existing = this.existing.filter((img) => img.id !== id);
    },

    removeNew(index) {
        this.newFiles.splice(index, 1);
        this.syncInput();
    },
}));

Alpine.data('transferCart', (initial) => ({
    itemOptions: initial.itemOptions || [],
    items: [],
    query: '',
    open: false,

    // Already-added items drop out of the pickable pool — a transfer line
    // is one row per item, so re-picking just means "edit the existing row".
    get filtered() {
        const chosen = new Set(this.items.map((i) => i.id));
        const pool = this.itemOptions.filter((o) => !chosen.has(o.id));
        if (!this.query) return pool;
        const q = this.query.toLowerCase();
        return pool.filter((o) => o.name.toLowerCase().includes(q));
    },

    addItem(opt) {
        this.items.push({
            id: opt.id,
            name: opt.name,
            unit: opt.unit,
            balance: opt.balance,
            trackBatch: opt.trackBatch,
            trackExpiry: opt.trackExpiry,
            trackSerial: opt.trackSerial,
            quantity: '',
            batch_no: '',
            expiry_date: '',
            serial_no: '',
        });
        this.query = '';
        this.open = false;
    },

    removeItem(id) {
        this.items = this.items.filter((i) => i.id !== id);
    },
}));

Alpine.data('purchaseCart', (initial) => ({
    itemOptions: initial.itemOptions || [],
    items: initial.items || [],
    query: '',
    open: false,
    discount: initial.discount ?? '',

    get filtered() {
        const chosen = new Set(this.items.map((i) => i.id));
        const pool = this.itemOptions.filter((o) => !chosen.has(o.id));
        if (!this.query) return pool;
        const q = this.query.toLowerCase();
        return pool.filter((o) => o.name.toLowerCase().includes(q));
    },

    get subtotal() {
        return this.items.reduce((sum, i) => sum + (Number(i.quantity) || 0) * (Number(i.unit_cost) || 0), 0);
    },

    get total() {
        return Math.max(this.subtotal - (Number(this.discount) || 0), 0);
    },

    addItem(opt) {
        this.items.push({
            id: opt.id,
            name: opt.name,
            unit: opt.unit,
            quantity: '',
            unit_cost: opt.cost || '',
        });
        this.query = '';
        this.open = false;
    },

    removeItem(id) {
        this.items = this.items.filter((i) => i.id !== id);
    },
}));

Alpine.data('saleCart', (initial) => ({
    itemOptions: initial.itemOptions || [],
    items: initial.items || [],
    query: '',
    open: false,
    discount: initial.discount ?? '',
    lookupUrl: initial.lookupUrl || null,
    scanCode: '',
    scanError: '',

    // A barcode scanner types the lot no and presses Enter. The same lot
    // again → one more piece on its line.
    async scan() {
        const code = this.scanCode.trim();
        if (!code || !this.lookupUrl) return;
        this.scanError = '';

        let opt = this.itemOptions.find((o) => (o.lot_no || '').toUpperCase() === code.toUpperCase());
        if (!opt) {
            const res = await fetch(this.lookupUrl + '&lot_no=' + encodeURIComponent(code), { headers: { Accept: 'application/json' } });
            if (!res.ok) {
                this.scanError = (await res.json().catch(() => ({}))).message || 'Lot not found.';
                return;
            }
            opt = await res.json();
            this.itemOptions.push(opt);
        }

        const line = this.items.find((i) => i.id === opt.id);
        if (line) {
            line.quantity = (Number(line.quantity) || 0) + 1;
        } else {
            this.addItem(opt);
            this.items[this.items.length - 1].quantity = 1;
        }
        this.scanCode = '';
    },

    get filtered() {
        const chosen = new Set(this.items.map((i) => i.id));
        const pool = this.itemOptions.filter((o) => !chosen.has(o.id));
        if (!this.query) return pool;
        const q = this.query.toLowerCase();
        return pool.filter((o) => o.name.toLowerCase().includes(q));
    },

    get subtotal() {
        return this.items.reduce((sum, i) => sum + (Number(i.quantity) || 0) * (Number(i.unit_price) || 0), 0);
    },

    get total() {
        return Math.max(this.subtotal - (Number(this.discount) || 0), 0);
    },

    addItem(opt) {
        this.items.push({
            id: opt.id,
            name: opt.name,
            unit: opt.unit,
            cost: opt.cost,
            quantity: '',
            unit_price: opt.price ?? '',
        });
        this.query = '';
        this.open = false;
    },

    removeItem(id) {
        this.items = this.items.filter((i) => i.id !== id);
    },
}));

Alpine.data('requisitionCart', (initial) => ({
    itemOptions: initial.itemOptions || [],
    items: initial.items || [],
    query: '',
    open: false,

    get filtered() {
        const chosen = new Set(this.items.map((i) => i.id));
        const pool = this.itemOptions.filter((o) => !chosen.has(o.id));
        if (!this.query) return pool;
        const q = this.query.toLowerCase();
        return pool.filter((o) => o.name.toLowerCase().includes(q));
    },

    addItem(opt) {
        this.items.push({
            id: opt.id,
            name: opt.name,
            unit: opt.unit,
            quantity: '',
        });
        this.query = '';
        this.open = false;
    },

    removeItem(id) {
        this.items = this.items.filter((i) => i.id !== id);
    },
}));

Alpine.data('quotationCart', (initial) => ({
    itemOptions: initial.itemOptions || [],
    items: initial.items || [],
    query: '',
    open: false,
    discount: initial.discount ?? '',

    get filtered() {
        const chosen = new Set(this.items.map((i) => i.id));
        const pool = this.itemOptions.filter((o) => !chosen.has(o.id));
        if (!this.query) return pool;
        const q = this.query.toLowerCase();
        return pool.filter((o) => o.name.toLowerCase().includes(q));
    },

    get subtotal() {
        return this.items.reduce((sum, i) => sum + (Number(i.quantity) || 0) * (Number(i.unit_price) || 0), 0);
    },

    get total() {
        return Math.max(this.subtotal - (Number(this.discount) || 0), 0);
    },

    addItem(opt) {
        this.items.push({
            id: opt.id,
            name: opt.name,
            unit: opt.unit,
            quantity: '',
            unit_price: opt.price || '',
        });
        this.query = '';
        this.open = false;
    },

    removeItem(id) {
        this.items = this.items.filter((i) => i.id !== id);
    },
}));

Alpine.data('posTerminal', (initial) => ({
    siteId: initial.siteId,
    accounts: initial.accounts || [],
    productsUrl: initial.productsUrl,
    checkoutUrl: initial.checkoutUrl,
    customersUrl: initial.customersUrl,

    query: '',
    results: [],
    highlightedIndex: -1,
    searching: false,
    searchTimer: null,
    scanFeedback: '',
    scanFeedbackTimer: null,

    cart: [],
    customer: null,
    discount: '',
    selectedAccountId: initial.accounts?.[0]?.id ?? null,
    cashTendered: '',
    referenceNo: '',

    heldSales: [],

    newCustomerName: '',
    newCustomerPhone: '',
    customerError: '',
    savingCustomer: false,

    submitting: false,
    checkoutError: '',

    init() {
        this.loadHeldSales();
        // Deferred: $refs to child x-data components (the customer
        // searchable-select) aren't registered yet while this element's
        // own init() is still running — Alpine walks the DOM top-down.
        this.$nextTick(() => this.loadDraft());
        this.$watch('cart', () => this.saveDraft());
        this.$watch('customer', () => this.saveDraft());
        this.$watch('discount', () => this.saveDraft());
    },

    draftKey() {
        return `pos_draft_${this.siteId}`;
    },

    heldKey() {
        return `pos_held_${this.siteId}`;
    },

    saveDraft() {
        localStorage.setItem(this.draftKey(), JSON.stringify({
            cart: this.cart,
            customer: this.customer,
            discount: this.discount,
        }));
    },

    loadDraft() {
        const raw = localStorage.getItem(this.draftKey());
        if (! raw) return;
        try {
            const draft = JSON.parse(raw);
            this.cart = draft.cart || [];
            this.customer = draft.customer || null;
            this.discount = draft.discount || '';
            this.syncCustomerSelect();
        } catch (e) { /* corrupt draft, ignore */ }
    },

    loadHeldSales() {
        try {
            this.heldSales = JSON.parse(localStorage.getItem(this.heldKey()) || '[]');
        } catch (e) {
            this.heldSales = [];
        }
    },

    saveHeldSales() {
        localStorage.setItem(this.heldKey(), JSON.stringify(this.heldSales));
    },

    holdSale() {
        if (! this.cart.length) return;
        this.heldSales.push({
            id: Date.now(),
            cart: this.cart,
            customer: this.customer,
            discount: this.discount,
            heldAt: new Date().toLocaleString(),
        });
        this.saveHeldSales();
        this.cart = [];
        this.customer = null;
        this.discount = '';
        this.syncCustomerSelect();
        this.$refs.scanInput?.focus();
    },

    openHeldSales() {
        window.dispatchEvent(new CustomEvent('open-modal', { detail: 'pos-held-sales' }));
    },

    resumeHeld(id) {
        const held = this.heldSales.find((h) => h.id === id);
        if (! held) return;
        this.cart = held.cart;
        this.customer = held.customer;
        this.discount = held.discount;
        this.syncCustomerSelect();
        this.heldSales = this.heldSales.filter((h) => h.id !== id);
        this.saveHeldSales();
        window.dispatchEvent(new CustomEvent('close-modal', { detail: 'pos-held-sales' }));
        this.$refs.scanInput?.focus();
    },

    deleteHeld(id) {
        this.heldSales = this.heldSales.filter((h) => h.id !== id);
        this.saveHeldSales();
    },

    syncCustomerSelect() {
        const el = this.$refs.customerSelect;
        if (! el || ! window.Alpine) return;
        window.Alpine.$data(el).select(this.customer
            ? { id: String(this.customer.id), name: `${this.customer.name} — ${this.customer.phone}` }
            : null);
    },

    selectCustomer(opt) {
        this.customer = opt ? { id: opt.id, name: opt.name.split(' — ')[0], phone: opt.phone } : null;
    },

    handleShortcut(event) {
        if (event.key === 'F9') {
            event.preventDefault();
            this.checkout();
        }
    },

    get selectedAccount() {
        return this.accounts.find((a) => a.id === this.selectedAccountId) || null;
    },

    get isCash() {
        return !!this.selectedAccount?.is_cash;
    },

    get subtotal() {
        return this.cart.reduce((sum, i) => sum + (Number(i.quantity) || 0) * (Number(i.price) || 0), 0);
    },

    get total() {
        return Math.max(this.subtotal - (Number(this.discount) || 0), 0);
    },

    get change() {
        return Math.max((Number(this.cashTendered) || 0) - this.total, 0);
    },

    search() {
        clearTimeout(this.searchTimer);
        const q = this.query.trim();
        this.highlightedIndex = -1;
        if (!q) {
            this.results = [];
            return;
        }
        this.searchTimer = setTimeout(() => {
            this.searching = true;
            axios.get(this.productsUrl, { params: { q } })
                .then((res) => { this.results = res.data.results; })
                .finally(() => { this.searching = false; });
        }, 250);
    },

    moveHighlight(delta) {
        if (! this.results.length) return;
        const next = (this.highlightedIndex < 0 ? -1 : this.highlightedIndex) + delta;
        this.highlightedIndex = Math.max(0, Math.min(this.results.length - 1, next));
    },

    // A barcode scanner types the code then sends Enter almost instantly —
    // often faster than the 250ms debounce above resolves — so Enter always
    // cancels any pending debounce and fires an immediate lookup instead of
    // trusting whatever `results` happens to hold at that moment.
    handleEnter() {
        clearTimeout(this.searchTimer);
        if (this.highlightedIndex >= 0 && this.results[this.highlightedIndex]) {
            this.addResult(this.results[this.highlightedIndex]);
            return;
        }
        const q = this.query.trim();
        if (! q) return;
        this.searching = true;
        axios.get(this.productsUrl, { params: { q } })
            .then((res) => {
                this.results = res.data.results;
                if (this.results.length === 1) {
                    this.addResult(this.results[0]);
                } else if (this.results.length > 1) {
                    this.highlightedIndex = 0;
                }
            })
            .finally(() => { this.searching = false; });
    },

    addResult(item) {
        const existing = this.cart.find((i) => i.id === item.id);
        if (existing) {
            if (existing.quantity < item.available_qty) existing.quantity += 1;
        } else if (item.available_qty > 0) {
            this.cart.push({
                id: item.id,
                name: item.name,
                unit: item.unit,
                price: item.price,
                quantity: 1,
                available_qty: item.available_qty,
            });
        }
        this.query = '';
        this.results = [];
        this.highlightedIndex = -1;
        this.flashScan(item.name);
        this.$refs.scanInput?.focus();
    },

    flashScan(name) {
        clearTimeout(this.scanFeedbackTimer);
        this.scanFeedback = `${name} added`;
        this.scanFeedbackTimer = setTimeout(() => { this.scanFeedback = ''; }, 1200);
    },

    incQty(row) {
        if (row.quantity < row.available_qty) row.quantity += 1;
    },

    decQty(row) {
        if (row.quantity > 1) row.quantity -= 1;
    },

    removeItem(id) {
        this.cart = this.cart.filter((i) => i.id !== id);
    },

    selectWalkIn() {
        this.customer = null;
        this.syncCustomerSelect();
    },

    openNewCustomer() {
        this.newCustomerName = '';
        this.newCustomerPhone = '';
        this.customerError = '';
        window.dispatchEvent(new CustomEvent('open-modal', { detail: 'pos-new-customer' }));
    },

    saveCustomer() {
        this.savingCustomer = true;
        this.customerError = '';
        axios.post(this.customersUrl, { name: this.newCustomerName, phone: this.newCustomerPhone })
            .then((res) => {
                this.customer = res.data;
                const el = this.$refs.customerSelect;
                if (el && window.Alpine) {
                    window.Alpine.$data(el).options.push({ id: String(res.data.id), name: `${res.data.name} — ${res.data.phone}`, phone: res.data.phone });
                }
                this.syncCustomerSelect();
                window.dispatchEvent(new CustomEvent('close-modal', { detail: 'pos-new-customer' }));
            })
            .catch((err) => {
                this.customerError = err.response?.data?.errors
                    ? Object.values(err.response.data.errors).flat().join(' ')
                    : 'Could not save customer.';
            })
            .finally(() => { this.savingCustomer = false; });
    },

    checkout() {
        if (this.cart.length === 0 || this.submitting) return;
        this.submitting = true;
        this.checkoutError = '';

        axios.post(this.checkoutUrl, {
            party_id: this.customer?.id ?? null,
            discount_amount: this.discount || 0,
            ledger_account_id: this.selectedAccountId,
            cash_tendered: this.isCash ? (this.cashTendered || null) : null,
            reference_no: this.isCash ? null : (this.referenceNo || null),
            items: this.cart.map((i) => ({ item: i.id, quantity: i.quantity })),
        })
            .then((res) => {
                window.open(res.data.receipt_url, '_blank');
                this.cart = [];
                this.customer = null;
                this.discount = '';
                this.cashTendered = '';
                this.referenceNo = '';
                this.syncCustomerSelect();
                localStorage.removeItem(this.draftKey());
                this.$refs.scanInput?.focus();
            })
            .catch((err) => {
                this.checkoutError = err.response?.data?.errors
                    ? Object.values(err.response.data.errors).flat().join(' ')
                    : 'Checkout failed.';
            })
            .finally(() => { this.submitting = false; });
    },
}));

window.Alpine = Alpine;
window.Chart = Chart;

Chart.defaults.font.family = 'Figtree, sans-serif';
Chart.defaults.color = '#64748b';

Alpine.start();
