#!/usr/bin/env bash
set -eu

fixture=$(cd "$(dirname "$0")" && pwd)
example=${EXAMPLE_MODULE:-package-source/magento2-loki-extensions-dev/YireoTraining_ExampleLokiAdminCmsPage}
module=YireoTraining_ExampleLokiAdminCmsPage
target=app/code/YireoTraining/ExampleLokiAdminCmsPage

test -f app/etc/env.php && test -f "$example/Controller/Adminhtml/Index/Form.php" || {
    echo "Run from a disposable Magento root with EXAMPLE_MODULE pointing to the example source." >&2
    exit 1
}
if [[ -L app/code || -L app/code/YireoTraining || -L "$target" || -e vendor/yireo-training/magento2-example-loki-admin-cms-page ]]; then
    echo "Refusing to overwrite an installed or symlinked example." >&2
    exit 1
fi
if [[ ! -e "$target" ]]; then
    mkdir -p "$target"/{Controller/Adminhtml/Index,etc/adminhtml,view/adminhtml/layout}
    cp "$example/registration.php" "$target/"
    cp "$example/Controller/Adminhtml/Index/Form.php" "$target/Controller/Adminhtml/Index/"
    cp "$example/etc/"{module,acl,loki_components}.xml "$target/etc/"
    cp "$example/etc/adminhtml/routes.xml" "$target/etc/adminhtml/"
    touch "$target/.loki-playwright-fixture"
fi
test -f "$target/.loki-playwright-fixture" || { echo "Existing app/code module is not this fixture." >&2; exit 1; }
cp "$example/Controller/Adminhtml/Index/Grid.php" "$target/Controller/Adminhtml/Index/"
cp "$fixture/"loki_admin_cms_page_index_{form,grid}.xml "$target/view/adminhtml/layout/"
cp "$fixture/menu.xml" "$target/etc/adminhtml/"
bin/magento module:enable "$module"
bin/magento setup:upgrade --keep-generated
bin/magento cache:clean config layout block_html
