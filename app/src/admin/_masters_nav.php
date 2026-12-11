<?php
declare(strict_types=1);

$masterTab = $masterTab ?? '';
$masterLinks = [
    ['key' => 'cities',         'label' => 'Cities',         'href' => base_url('admin/cities.php')],
    ['key' => 'pincodes',       'label' => 'Pincodes',       'href' => base_url('admin/pincodes.php')],
    ['key' => 'localities',     'label' => 'Localities',     'href' => base_url('admin/localities.php')],
    ['key' => 'property_types', 'label' => 'Property Types', 'href' => base_url('admin/property_types.php')],
    ['key' => 'amenities',      'label' => 'Amenities',      'href' => base_url('admin/amenities.php')],
];
?>
<div class="mb-3">
    <ul class="nav nav-pills eh-pill-tabs flex-wrap">
        <?php foreach ($masterLinks as $tab): ?>
            <li class="nav-item">
                <a class="nav-link<?= $masterTab === $tab['key'] ? ' active' : '' ?>"
                   href="<?= e($tab['href']) ?>">
                    <?= e($tab['label']) ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
