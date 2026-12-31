# Loki_AdminComponents

<!-- badges.specs.start -->
<div class="github-specs-badges">

![Magento version](https://img.shields.io/badge/Magento-2.4.6%20%7C%202.4.9-orange)
![PHP version](https://img.shields.io/badge/PHP-8.2%E2%80%938.5-777BB4)
![License](https://img.shields.io/badge/License-OSL--3.0-blue)
![Latest Version](https://img.shields.io/packagist/v/loki/magento2-admin-components)

</div>
<!-- badges.specs.end -->


**This Magento 2 module allows for developers to build admin grids and admin forms in the Magento 2 Admin Panel in
a faster way. No more ugly UiComponents that nobody understands. Create grids and forms quickly. And gradually add
features to them, without getting stuck.**

The LokiAdminComponents are based on the [Loki Components](https://github.com/LokiExtensions/Loki_Components) module which is also used in the [LokiCheckout](https://loki-checkout.com/). However, this admin tool shows that the Loki Extension suite can be applied in many more places.

*Note that this library makes use of Alpine.js in the Magento Admin Panel. As for CSS, we stick to the native Magento Admin Panel classes instead: Everything looks the same.*

## Installation
```bash
composer require loki/magento2-admin-components
bin/magento module:enable Loki_AdminComponents Loki_Components Loki_CssUtils Loki_Base
```

## Getting started with a grid
First create a module that generates a page in the Admin Panel (`etc/module.xml`, `registration.php`, a backend controller action class, perhaps `acl.xml` and `menu.xml`). 

In your new XML layout file, add the following:

```xml
<?xml version="1.0"?>
<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:noNamespaceSchemaLocation="urn:magento:module:View/Layout:etc/page_configuration.xsd">
    <update handle="loki_admin_components_grid"/>

    <body>
        <referenceContainer name="content">
            <block
                name="yireo-training.example-admin.grid"
                template="Loki_AdminComponents::grid.phtml">
                <arguments>
                    <argument name="provider" xsi:type="string">
                        Magento\Catalog\Api\ProductRepositoryInterface
                    </argument>
                </arguments>
            </block>
        </referenceContainer>
    </body>
</page>
```

And you're done. After refreshing the Magento cache, you now have a product grid.

Refer to the [documentation](https://loki-extensions.com/docs/admin-components/grid) for fine-tuning this grid.

## Getting started with a form
Again, first create a module that generates a page in the Admin Panel (`etc/module.xml`, `registration.php`, a backend controller action class, perhaps `acl.xml` and `menu.xml`).

In your new XML layout file, add the following:

```xml
<?xml version="1.0"?>
<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:noNamespaceSchemaLocation="urn:magento:module:View/Layout:etc/page_configuration.xsd">
    <update handle="loki_admin_components_form"/>

    <body>
        <referenceContainer name="content">
            <block
                name="yireo-training.example-admin.form"
                template="Loki_AdminComponents::form.phtml">
                <arguments>
                    <argument name="provider" xsi:type="string">
                        Magento\Catalog\Api\ProductRepositoryInterface
                    </argument>
                </arguments>
            </block>
        </referenceContainer>
    </body>
</page>
```

And you're done. After refreshing the Magento cache, you now have a basic product form.

Refer to the [documentation](https://loki-extensions.com/docs/admin-components/form) for fine-tuning this form.

## Permissions (ACL)
Every AJAX request of a grid or form requires an admin login. Use the following block arguments to require extra ACL resources:

- `acl_resource`: Required for every request of the component (viewing, searching, saving);
- `save_acl_resource`: Required for the form actions `save` and `duplicate` and for inline editing in a grid;
- `delete_acl_resource`: Required for the form action `delete`;

The `acl_resource` argument is mandatory: without it, a grid shows no items and a form loads no item (a warning is logged). Write actions are denied unless the corresponding action-specific resource is explicitly configured and granted. `acl_resource` does not grant write access on its own.

Every refresh, search, sort, filter and page change of a grid is an AJAX request to `loki_components/index/html`, which Loki_Components protects with the ACL resource `Loki_Components::index` (shown as **Loki Components** in the role resources). An admin role that only holds your own resources (and their parents) can open the grid page, but gets HTTP 403 on every refresh. Add **Loki Components** to every role that may use a Loki grid or form.

The `save` action only writes fields that are visible and not hidden (and not of type `view`). Set `editable` to `true` or `false` on a field to override this.

Only the form fields and the primary key of an item are sent to the browser. Add other properties via the block argument `additional_item_data` (an array of property names).

A field with `depends` is shown only when the item's `propertyName` matches the configured `propertyValue`. For example, `depends` with `propertyName` set to `mode` and `propertyValue` set to `custom` makes a required field mandatory only in custom mode. Boolean switches compare as `1` or `0`. Hiding the field this way does not clear its value or change which fields may be saved.

The `field_attributes` of a field are rendered as HTML attributes. Attribute names like `@click`, `:value` or `x-*` are evaluated as JavaScript by Alpine.js, so never fill `field_attributes` with values that come from users or the database.

Submitted values are cleaned by the `security` filter of Loki Components. Fields with `allow_html` set to `true` (and fields of type `editor`) are saved as raw HTML: escape or purify their values when outputting them.

Inline editing is opt-in per column, by setting the cell template of that column to `Loki_AdminComponents::grid/cell/inline_edit.phtml` (for instance via the `cell_templates` block argument).

Buttons of actions that the current admin user is not allowed to perform (like **Delete**) are hidden. Mass actions and cell actions point to your own controllers, so protect those via their `ADMIN_RESOURCE`.

```xml
<argument name="acl_resource" xsi:type="string">Vendor_Module::items</argument>
<argument name="save_acl_resource" xsi:type="string">Vendor_Module::items_save</argument>
<argument name="delete_acl_resource" xsi:type="string">Vendor_Module::items_delete</argument>
```

Items of `mass_actions` and `row_actions` can have an `acl_resource` too, so that they are hidden for admin users without that permission. Mass action objects (`MassActionInterface`) are checked via their `getAclResource()` method (for `MassAction`, the `acl_resource` key of its data). Row actions that change data should not be plain links: with `post` set to `true`, the row action submits a POST request with the form key, after an optional `confirm` message.

```xml
<argument name="row_actions" xsi:type="array">
    <item name="delete" xsi:type="array">
        <item name="label" xsi:type="string" translate="true">Delete</item>
        <item name="url" xsi:type="string">vendor_module/items/delete</item>
        <item name="post" xsi:type="boolean">true</item>
        <item name="confirm" xsi:type="string" translate="true">Are you sure you want to delete this item?</item>
        <item name="acl_resource" xsi:type="string">Vendor_Module::items_delete</item>
    </item>
</argument>
```

## Accessibility
Grids and forms are meant to be operated with a keyboard and a screen reader: sorting, the selection menu, mass actions and row actions are native buttons, disclosure buttons expose `aria-expanded` and `aria-controls`, Escape closes the menus and returns focus to their toggle, and selection checkboxes have a translated label. A form only renders a heading (`<h2>`) when its block has a `label`. If you override `grid/table.phtml`, `grid/massactions.phtml`, `form.phtml` or the mass-actions component partial in a theme, copy these attributes and handlers as well.

## Using core UI components (listings and forms)
A grid or form can also be driven by an existing UI component of Magento (like `cms_page_listing` or `customer_form`). The columns, filters, mass actions, row actions, fields and buttons then come from the UI component XML (including the modifiers of its data provider), and the grid or form uses the same data as `mui/index/render`. Saving, deleting, mass actions, inline editing and exports are posted (with MUI-compatible payloads) to the original core controllers, and grids share their bookmarks (including saved views) with the core grid.

Inline editing of such a grid applies the validation rules of the column editors (`required-entry` and `validate-number`) before posting: an invalid value is not posted and shows an accessible error message at the field. The same rules are checked on the server for posts of the Loki grid, so an empty value cannot be saved in a column whose editor is `required-entry`.

```xml
<update handle="loki_admin_components_grid"/>
<referenceContainer name="content">
    <block name="vendor_module.grid" template="Loki_AdminComponents::grid.phtml">
        <arguments>
            <argument name="ui_component" xsi:type="string">cms_page_listing</argument>
            <argument name="ui_component_route" xsi:type="string">cms/page</argument>
            <argument name="acl_resource" xsi:type="string">Magento_Cms::page</argument>
        </arguments>
    </block>
</referenceContainer>
```

Use the handle `loki_admin_components_form` and the template `Loki_AdminComponents::form.phtml` for a form (like `cms_page_form`). Remember to add the block name to `etc/loki_components.xml` (group `loki_admin.grid` or `loki_admin.form`).

Block arguments:

- `ui_component`: the name of the UI component (listing or form);
- `ui_component_route`: the core route (like `cms/page`) that is used for URLs with a `*` in the UI component;
- `ui_component_params` (grid): request parameters for the data provider of an embedded listing (like `parent_id` of `customer_address_listing`);
- `ui_row_actions` (grid): overrides for row actions by action name, with a `url` and `params` (like an action that opens a modal in core);
- `ui_buttons` (grid and form): extra link buttons by name, with a `label`, `url`, `params` and `class`;
- `ui_post_params` (form): extra values that are posted with the form (like `parent_id` of an address);
- `ui_excluded_fieldsets` and `ui_excluded_fields` (form): fieldsets (including their child fieldsets) and fields (by code, like `product__category_ids`) that are not shown, while their data is still posted;
- `index_url` and `index_url_params` (form): the page to return to.

The values of `params` can be `request:<name>` (a request parameter), `row:<field>` (a field of the grid row) or a literal value.

Core routes can be mapped to Loki routes (for row actions, buttons and the redirects of the core controllers after posting from a Loki page) via DI:

```xml
<type name="Loki\AdminComponents\UiComponent\UiUrlRewriter">
    <arguments>
        <argument name="rewrites" xsi:type="array">
            <item name="cms/page/edit" xsi:type="string">loki_cms_page/index/form</item>
        </argument>
    </arguments>
</type>
```

Examples are the modules `Loki_AdminCmsPage`, `Loki_AdminCmsBlock`, `Loki_AdminCustomer`, `Loki_AdminProduct`, `Loki_AdminSales`, `Loki_AdminUrlRewrite`, `Loki_AdminCustomerGroup` and `Loki_AdminSearchSynonyms`.

## Examples
As a demo, you could opt to install the following examples:

- [YireoTraining_ExampleLokiAdminProducts](https://github.com/yireo-training/YireoTraining_ExampleLokiAdminProducts) - a product repository-based grid with various modifications including inline editing of the product name; 
- [YireoTraining_ExampleLokiAdminCmsPage](https://github.com/yireo-training/YireoTraining_ExampleLokiAdminCmsPage) - a bare-bones repository-based implementation that is ugly, but it shows what you get with minimal effort;
- [YireoTraining_ExampleLokiAdminArrayGrid](https://github.com/yireo-training/YireoTraining_ExampleLokiAdminArrayGrid) - a bare-bones array-based grid;
- [YireoTraining_YireoTraining_ExampleLokiAdminEavEntityType](https://github.com/yireo-training/YireoTraining_YireoTraining_ExampleLokiAdminEavEntityType) - a bare-bones collection-based grid to display EAV entity types;

![Screenshot of YireoTraining_ExampleLokiAdminProducts](loki-admin-grid-products.png)

## Features

### Grid features
- Autodetection of columns
- Search
- Pagination
- Sorting columns
- Custom cell templates
- Inline editing
- Filters
- Mass Actions
- Custom cell templates
- ... (more docs coming soon)

### Grid provider handlers
- `repository`
- `collection`
- `array`

### Form features
- Autodetection of columns
- Field-types (`select`, `input`, `number`, `datetime`, etc) with option to configure more
- Searchable select field (`combobox`): an accessible ARIA combobox that filters the options (also of an `OptionSourceInterface` with option groups) in the browser while typing
- Form actions (*Back, Save and Close, Save and Continue, Delete, etc)
- Entity select fields (`customer_select`, `order_select`, `product_select`) that require the ACL resource of that entity (override it with the field argument `acl_resource`) and can open a selection popup (`loki_admin_components/index/entity/entity_type/<type>`); add popup types via the `entityTypes` argument of `Loki\AdminComponents\Controller\Adminhtml\Index\Entity` plus a layout handle `loki_admin_components_entity_<type>`
- ... (more docs coming soon)

### Documentation
See [https://loki-extensions.com/docs/admin-components](https://loki-extensions.com/docs/admin-components)

# Todo
- Extension Attributes
- Filesystem navigation
- Tiles instead of grid layout
- Delete add confirmation
- Add custom SearchCriteriaBuilder via repository addons
- Switch field for enabled/disabled column within grid
- Export selected to CSV, JSON, XSLX

## Current status

<!-- badges.test.start -->
<div class="github-pipeline-badges">

![Static Tests](https://img.shields.io/github/actions/workflow/status/LokiExtensions/Loki_AdminComponents/static-tests.yml?label=static-tests)
![Unit Tests](https://img.shields.io/github/actions/workflow/status/LokiExtensions/Loki_AdminComponents/unit-tests.yml?label=unit-tests)
![Integration Tests](https://img.shields.io/github/actions/workflow/status/LokiExtensions/Loki_AdminComponents/integration-tests.yml?label=integration-tests)
![Playwright](https://img.shields.io/github/actions/workflow/status/LokiExtensions/Loki_AdminComponents/playwright.yml?label=playwright)
![DI Compilation](https://img.shields.io/github/actions/workflow/status/LokiExtensions/Loki_AdminComponents/compile.yml?label=compile)

</div>
<!-- badges.test.end -->

## Native content authoring

The `editor` field (including imported UI `wysiwyg` fields) uses Magento's native
WYSIWYG component and configuration. When Page Builder is installed and enabled,
Magento selects its Page Builder component. The `pagebuilder` field is an alias
for this same integration, not a separate editor implementation.

Media gallery, widget and variable insertion use Magento's normal dialogs and
permissions. The bridge does not expand directives or rewrite stored HTML.
Saving waits for Page Builder rendering to finish. Editor configuration belongs
in Magento's native configuration providers; the legacy direct-TinyMCE toolbar
settings do not affect this integration.

CMS, Widget and Variable are optional. If one of these modules is
disabled, the field falls back to Magento's plain textarea instead of attempting
to load an unavailable editor. Page Builder is optional.
