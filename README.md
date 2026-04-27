# Statamic Mauve Products

Statamic 6 addon that adds a `product_list` page block. The block emits a placeholder
`<div data-mauve-product-list data-pzns="...">` into the prerendered HTML; the
[`caesargustav/mauve-external-cms-bundle`](https://github.com/caesargustav/mauve-external-cms-bundle)
Symfony bundle hydrates that placeholder with live product data on shop requests.

## Status

Currently a scaffold; functionality is being added incrementally.

## Install

The package is private and distributed via GitHub. Add the VCS repository and
require the package in your Statamic site's `composer.json`:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "git@github.com:caesargustav/statamic-mauve-products.git"
        }
    ],
    "require": {
        "caesargustav/statamic-mauve-products": "dev-main"
    }
}
```

Once a stable version is tagged, switch to a constraint like `^1.0`.

Then:

```bash
composer require caesargustav/statamic-mauve-products
php please vendor:publish --tag=mauve-products-config
php please vendor:publish --tag=mauve-products-fieldsets
```

## Fieldset usage

Import the published `product_list_set` into a page blueprint's Bard or Replicator field:

```yaml
sets:
  product_list:
    import: 'mauve-products::product_list_set'
```

## Environment variables

| Variable               | Description                                   |
| ---------------------- | --------------------------------------------- |
| `MAUVE_API_BASE_URL`   | Mauve API base URL used by the picker lookup. |
| `MAUVE_API_USER`       | Basic-auth user for the Mauve API.            |
| `MAUVE_API_PASSWORD`   | Basic-auth password for the Mauve API.        |

## Output contract

The addon emits a placeholder element of the shape:

```html
<div data-mauve-product-list data-pzns="123,456,789"></div>
```

The Symfony shop bundle (`caesargustav/mauve-external-cms-bundle`) detects this
element on shop requests and replaces it with rendered product data. Details
will be filled in as the addon's functionality is built out incrementally.

## Development

```bash
composer install
vendor/bin/pest
```
