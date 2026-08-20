<template>
    <div class="mauve-product-picker">
        <div v-if="rows.length === 0" class="text-sm text-gray-500 mb-2">
            {{ __('mauve-products::ui.no_rows', 'No products yet.') }}
        </div>

        <div
            v-for="(row, index) in rows"
            :key="row._id"
            class="item"
        >
            <div class="item-move"></div>
            <div class="item-inner flex items-center gap-3 p-2">
                <input
                    type="text"
                    class="input-text w-32"
                    :value="row.pzn"
                    :placeholder="__('mauve-products::ui.product_number_placeholder', 'Produktnummer')"
                    inputmode="numeric"
                    pattern="[0-9]{7,14}"
                    :readonly="readOnly"
                    @input="onPznInput(index, $event)"
                    @blur="lookup(index)"
                />

                <div class="flex-1 flex items-center gap-3 min-w-0">
                    <template v-if="row.state === 'loading'">
                        <span class="loading-icon"></span>
                        <span class="text-sm text-gray-500">{{ __('mauve-products::ui.loading', 'Loading') }}…</span>
                    </template>
                    <template v-else-if="row.state === 'ok' && row.product">
                        <img
                            v-if="row.product.image_url"
                            :src="row.product.image_url"
                            :alt="row.product.name"
                            class="w-10 h-10 object-contain rounded border"
                        />
                        <span class="text-sm truncate">{{ row.product.name }}</span>
                    </template>
                    <template v-else-if="row.state === 'error'">
                        <span class="text-sm text-red-500">{{ row.message }}</span>
                    </template>
                </div>

                <button
                    type="button"
                    class="btn-flat text-red-500"
                    :aria-label="__('mauve-products::ui.remove', 'Remove')"
                    :disabled="readOnly"
                    @click="removeRow(index)"
                >
                    &times;
                </button>
            </div>
        </div>

        <button
            type="button"
            class="btn mt-2"
            :disabled="readOnly"
            @click="addRow"
        >
            + {{ __('mauve-products::ui.add', 'Add product') }}
        </button>
    </div>
</template>

<script>
const PRODUCT_NUMBER_REGEX = /^[0-9]{7,14}$/;
let _uid = 0;
const nextId = () => `mpp_${++_uid}`;

export default {
    props: {
        value: { required: true },
        config: { type: Object, default: () => ({}) },
        handle: { type: String, required: true },
        meta: { type: Object, default: () => ({}) },
        readOnly: { type: Boolean, default: false },
    },

    emits: ['update:value', 'input', 'focus', 'blur'],

    data() {
        return {
            rows: this.hydrate(this.value),
        };
    },

    watch: {
        value(newVal) {
            const incoming = JSON.stringify((newVal || []).map((r) => ({ pzn: r?.pzn ?? '' })));
            const current = JSON.stringify(this.rows.map((r) => ({ pzn: r.pzn })));
            if (incoming === current) return;
            this.rows = this.hydrate(newVal);
        },
    },

    mounted() {
        this.rows.forEach((row, i) => {
            if (PRODUCT_NUMBER_REGEX.test(row.pzn) && row.state === 'idle') this.lookup(i);
        });
    },

    methods: {
        hydrate(value) {
            if (!Array.isArray(value)) return [];
            return value.map((row) => ({
                _id: nextId(),
                pzn: row && typeof row.pzn !== 'undefined' ? String(row.pzn) : '',
                state: 'idle',
                product: null,
                message: null,
            }));
        },

        emitChange() {
            const out = this.rows.map((r) => ({ pzn: r.pzn }));
            this.$emit('update:value', out);
            this.$emit('input', out);
        },

        addRow() {
            this.rows.push({ _id: nextId(), pzn: '', state: 'idle', product: null, message: null });
            this.emitChange();
        },

        removeRow(i) {
            this.rows.splice(i, 1);
            this.emitChange();
        },

        onPznInput(i, e) {
            this.rows[i].pzn = e.target.value.trim();
            this.rows[i].state = 'idle';
            this.rows[i].product = null;
            this.rows[i].message = null;
            this.emitChange();
        },

        async lookup(i) {
            const row = this.rows[i];
            if (!row || !row.pzn) return;
            if (!PRODUCT_NUMBER_REGEX.test(row.pzn)) {
                row.state = 'error';
                row.message = this.__('mauve-products::ui.invalid_format', 'Invalid format');
                return;
            }
            row.state = 'loading';
            row.message = null;

            const cpUrl = (window.Statamic && Statamic.$config && Statamic.$config.get)
                ? Statamic.$config.get('cpUrl', '/cp')
                : '/cp';
            const url = `${cpUrl.replace(/\/$/, '')}/mauve-products/lookup?pzn=${encodeURIComponent(row.pzn)}`;

            try {
                const http = window.axios || null;
                let data, status;
                if (http) {
                    const res = await http.get(url, { validateStatus: () => true });
                    data = res.data;
                    status = res.status;
                } else {
                    const res = await fetch(url, { credentials: 'same-origin' });
                    status = res.status;
                    data = await res.json().catch(() => ({}));
                }
                if (status === 200 && data && data.ok) {
                    row.state = 'ok';
                    row.product = data.product;
                } else if (status === 404) {
                    row.state = 'error';
                    row.message = this.__('mauve-products::ui.unknown_product_number', 'Unknown product number');
                } else if (status === 422) {
                    row.state = 'error';
                    row.message = this.__('mauve-products::ui.invalid_format', 'Invalid format');
                } else {
                    row.state = 'error';
                    row.message = this.__('mauve-products::ui.unavailable', 'API unavailable');
                }
            } catch (e) {
                row.state = 'error';
                row.message = this.__('mauve-products::ui.unavailable', 'API unavailable');
            }
        },

        __(key, fallback) {
            return (typeof window !== 'undefined' && typeof window.__ === 'function')
                ? window.__(key, fallback)
                : fallback;
        },
    },
};
</script>
