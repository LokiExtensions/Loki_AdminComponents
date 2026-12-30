# Save & Duplicate browser fixture

Use only in a disposable Magento installation with `Magento_Newsletter` and `Loki_AdminComponents` enabled. From the module folder, after `hersir go` and before any tests or production compilation, run:

```sh
hersir exec -- bash vendor/loki/magento2-admin-components/Test/Playwright/fixtures/install.sh
```

The script copies the existing training example's route, ACL, controller and component registration into `app/code`. Set `EXAMPLE_MODULE` inside the container if the training checkout is not in the default Hersir mount. No Composer package or source checkout is modified. Discard the disposable instance after the run.

Set `MAGENTO_ADMIN_USER` and `MAGENTO_ADMIN_PASSWORD` in the Playwright runner's environment to the local test administrator. Set `MAGENTO_BACKEND_FRONTNAME` if the admin path is not `admin`. Run `hersir playwright save-and-duplicate.spec.ts` from the module folder. The spec creates its own row and removes all rows for its unique marker, including copies.

Open the authenticated admin route `loki_admin_cms_page/index/form/id/<template_id>/` using a full-access test admin. The production form renders `input[name="template_subject"]` (label **Subject**) and the standard **Save & Duplicate** button for an existing row.

Run the row helper from the Magento root inside the container with `magerun2` on `PATH`. Pass a fresh lowercase UUID per test. It seeds an **inactive** newsletter template (active ones reject duplicate codes). The hidden sender name marks this test's rows independently of the edited subject.

```sh
helper=vendor/loki/magento2-admin-components/Test/Playwright/fixtures/rows.sh
bash "$helper" seed "$uuid"     # Newly inserted template ID.
bash "$helper" query "$uuid"    # ID<TAB>subject, one row per line in ID order, no header.
bash "$helper" cleanup "$uuid"  # Number of rows deleted.
```

`install.sh` also installs a grid fixture (menu entry **Keyboard Grid Fixture**, layout `loki_admin_cms_page_index_grid.xml`) on the CMS pages repository. Its mass actions point at nonexistent `loki_admin_cms_page/fixture/*` URLs, which `grid-keyboard-accessibility.spec.ts` intercepts, so no page is ever changed. Run that spec with `hersir playwright grid-keyboard-accessibility.spec.ts`; it needs the same admin credentials and `PHP_CONTAINER`/`MAGENTO_ROOT` settings as the Save & Duplicate spec and resets the bookmarks of the namespace `loki_keyboard_fixture`.
