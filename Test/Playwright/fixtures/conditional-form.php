<?php declare(strict_types=1);

use Loki\AdminComponents\Form\Field\FieldFactory;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;

$root = $_SERVER['argv'][1] ?? '';
if (PHP_SAPI !== 'cli' || $root === '') {
    exit(1);
}

require $root . '/app/bootstrap.php';

$om = Bootstrap::create($root, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode(Area::AREA_ADMINHTML);
$fields = $om->get(FieldFactory::class);
$templates = dirname(__DIR__, 3) . '/view/adminhtml/templates';
$renderField = static function (array $definition) use ($fields): string {
    $field = $fields->createWithBlock($definition);
    return $field->getBlock()->setData('field', $field)->toHtml();
};
?>
<script>
    const LokiComponentType = {
        item: {mode: 'automatic', detail: ''},
        dependentFieldVisibility: {detail: true, server_note: true},
        post(data) {
            document.querySelector('output').textContent = JSON.stringify(data.item);
        }
    };
</script>
<?php foreach (glob($templates . '/script/component-partial/*-component-partial.phtml') as $partial): ?>
    <?php require $partial; ?>
<?php endforeach; ?>
<?php require $templates . '/script/component-type/form-component-type.phtml'; ?>
<?php require $templates . '/script/component-type/grid-component-type.phtml'; ?>
<?php require $templates . '/script/component/form-component.phtml'; ?>
<?php require $templates . '/script/component/grid-component.phtml'; ?>
<section x-data="LokiAdminFormComponent">
    <?php foreach ([
        ['code' => 'mode', 'label' => 'Mode'],
        [
            'code' => 'detail',
            'label' => 'Detail',
            'required' => true,
            'depends' => ['propertyName' => 'mode', 'propertyValue' => 'custom'],
        ],
        [
            'code' => 'server_note',
            'label' => 'Server note',
            'depends' => ['propertyName' => 'internal_mode', 'propertyValue' => 'enabled'],
        ],
        [
            'code' => 'private_note',
            'label' => 'Private note',
            'depends' => ['propertyName' => 'internal_mode', 'propertyValue' => 'disabled'],
        ],
    ] as $definition): ?>
        <?= $renderField($definition) ?>
    <?php endforeach; ?>
    <button type="button" @click="saveAndContinueAction">Save and continue</button>
    <output></output>
</section>
<section x-data="LokiAdminGridComponent">
    <?= $renderField(['code' => 'mode', 'label' => 'Filter mode', 'scope' => 'gridFilters', 'alpine_setter' => 'setGridFilter']) ?>
    <?= $renderField([
        'code' => 'term',
        'label' => 'Filter term',
        'scope' => 'gridFilters',
        'alpine_setter' => 'setGridFilter',
        'depends' => ['propertyName' => 'mode', 'propertyValue' => 'custom'],
    ]) ?>
</section>
