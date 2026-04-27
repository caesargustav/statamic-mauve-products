import MauveProductPickerFieldtype from './components/MauveProductPickerFieldtype.vue';

// `Statamic` is provided as a window global by the CP at runtime.
// We register the component name that matches the PHP fieldtype's
// $component property: `mauve-product-picker`. Statamic resolves the
// fieldtype Vue component as `<handle>-fieldtype`, so we register both
// the bare name and the suffixed name to be safe across versions.
Statamic.booting(() => {
    Statamic.$components.register('mauve-product-picker', MauveProductPickerFieldtype);
    Statamic.$components.register('mauve-product-picker-fieldtype', MauveProductPickerFieldtype);
});
