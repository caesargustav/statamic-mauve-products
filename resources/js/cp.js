import MauveProductPickerFieldtype from './components/MauveProductPickerFieldtype.vue';

Statamic.booting(() => {
    Statamic.$components.register('mauve-product-picker-fieldtype', MauveProductPickerFieldtype);
});
