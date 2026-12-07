<?php
declare(strict_types=1);

if (!function_exists('adminEsc')) {
    require_once __DIR__ . '/ui.php';
}

if (!function_exists('adminFilterBar')) {
    function adminFilterBar(array $opts): void
    {
        $action = (string)($opts['action'] ?? 'index.php');
        $search = is_array($opts['search'] ?? null) ? $opts['search'] : null;
        $selects = is_array($opts['selects'] ?? null) ? $opts['selects'] : [];
        $dates = is_array($opts['dates'] ?? null) ? $opts['dates'] : [];
        $hidden = is_array($opts['hidden'] ?? null) ? $opts['hidden'] : [];
        $hasFilters = !empty($opts['has_filters']);
        $clearUrl = (string)($opts['clear_url'] ?? $action);
        $submitLabel = (string)($opts['submit_label'] ?? 'Filtrar');
        $showSubmit = array_key_exists('show_submit', $opts) ? (bool)$opts['show_submit'] : true;
        $formAttrs = is_array($opts['form_attrs'] ?? null) ? $opts['form_attrs'] : [];
        $formAttrs['method'] = 'GET';
        $formAttrs['action'] = $action;
        $formAttrs['class'] = trim('admin-filter-form ' . (string)($formAttrs['class'] ?? ''));
        ?>
        <div class="admin-filter-toolbar mb-3">
            <form<?php echo adminBuildAttrs($formAttrs); ?>>
                <?php foreach ($hidden as $hName => $hVal):
                    if (!is_string($hName) || $hName === '' || $hVal === null || $hVal === false) {
                        continue;
                    }
                    ?>
                    <input type="hidden" name="<?php echo adminEsc($hName); ?>" value="<?php echo adminEsc((string)$hVal); ?>">
                <?php endforeach; ?>

                <?php if ($search !== null):
                    $sName = (string)($search['name'] ?? 'busca');
                    $sValue = (string)($search['value'] ?? '');
                    $sPlaceholder = (string)($search['placeholder'] ?? 'Buscar...');
                    $sAttrs = is_array($search['attrs'] ?? null) ? $search['attrs'] : [];
                    $sAttrs['type'] = 'text';
                    $sAttrs['name'] = $sName;
                    $sAttrs['class'] = trim('admin-filter-input ' . (string)($sAttrs['class'] ?? ''));
                    $sAttrs['placeholder'] = $sPlaceholder;
                    $sAttrs['value'] = $sValue;
                    if (!empty($search['id'])) {
                        $sAttrs['id'] = (string)$search['id'];
                    }
                    if (!empty($search['aria_label'])) {
                        $sAttrs['aria-label'] = (string)$search['aria_label'];
                    } elseif (!isset($sAttrs['aria-label']) && $sPlaceholder !== '') {
                        $sAttrs['aria-label'] = $sPlaceholder;
                    }
                    ?>
                    <div class="admin-filter-search-pill">
                        <i class="fa-solid fa-magnifying-glass admin-filter-search-icon" aria-hidden="true"></i>
                        <input<?php echo adminBuildAttrs($sAttrs); ?>>
                    </div>
                <?php endif; ?>

                <?php foreach ($selects as $sel):
                    if (!is_array($sel)) {
                        continue;
                    }
                    $selName = (string)($sel['name'] ?? '');
                    $selValue = (string)($sel['value'] ?? '');
                    $selLabel = trim((string)($sel['label'] ?? ($sel['aria_label'] ?? '')));
                    $selOptions = is_array($sel['options'] ?? null) ? $sel['options'] : [];
                    $selAttrs = is_array($sel['attrs'] ?? null) ? $sel['attrs'] : [];
                    $selAttrs['name'] = $selName;
                    $selAttrs['class'] = trim('admin-filter-select ' . (string)($selAttrs['class'] ?? ''));
                    if (!empty($sel['id'])) {
                        $selAttrs['id'] = (string)$sel['id'];
                    }
                    if (!empty($sel['aria_label'])) {
                        $selAttrs['aria-label'] = (string)$sel['aria_label'];
                    }
                    if (!empty($sel['onchange_submit'])) {
                        $selAttrs['onchange'] = 'this.form.submit()';
                    }
                    ?>
                    <div class="admin-filter-pill">
                        <?php if ($selLabel !== ''): ?>
                            <span class="admin-filter-pill-label"><?php echo adminEsc($selLabel); ?></span>
                        <?php endif; ?>
                        <select<?php echo adminBuildAttrs($selAttrs); ?>>
                            <?php foreach ($selOptions as $optVal => $optLabel): ?>
                                <option value="<?php echo adminEsc((string)$optVal); ?>"<?php echo ((string)$optVal === $selValue) ? ' selected' : ''; ?>>
                                    <?php echo adminEsc((string)$optLabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endforeach; ?>

                <?php foreach ($dates as $dt):
                    if (!is_array($dt)) {
                        continue;
                    }
                    $dtName = (string)($dt['name'] ?? '');
                    $dtValue = (string)($dt['value'] ?? '');
                    $dtLabel = trim((string)($dt['label'] ?? ''));
                    $dtAttrs = is_array($dt['attrs'] ?? null) ? $dt['attrs'] : [];
                    $dtAttrs['type'] = 'date';
                    $dtAttrs['name'] = $dtName;
                    $dtAttrs['value'] = $dtValue;
                    $dtAttrs['class'] = trim('admin-filter-date ' . (string)($dtAttrs['class'] ?? ''));
                    if (!empty($dt['id'])) {
                        $dtAttrs['id'] = (string)$dt['id'];
                    }
                    if (!empty($dt['aria_label'])) {
                        $dtAttrs['aria-label'] = (string)$dt['aria_label'];
                    } elseif ($dtLabel !== '') {
                        $dtAttrs['aria-label'] = $dtLabel;
                    }
                    ?>
                    <div class="admin-filter-pill">
                        <?php if ($dtLabel !== ''): ?>
                            <span class="admin-filter-pill-label"><?php echo adminEsc($dtLabel); ?></span>
                        <?php endif; ?>
                        <input<?php echo adminBuildAttrs($dtAttrs); ?>>
                    </div>
                <?php endforeach; ?>

                <?php if ($showSubmit || ($hasFilters && $clearUrl !== '')): ?>
                    <div class="admin-filter-actions">
                        <?php if ($showSubmit): ?>
                            <button type="submit" class="btn btn-outline-secondary btn-sm admin-filter-submit">
                                <i class="fa-solid fa-sliders me-1"></i><?php echo adminEsc($submitLabel); ?>
                            </button>
                        <?php endif; ?>
                        <?php if ($hasFilters && $clearUrl !== ''): ?>
                            <a href="<?php echo adminEsc($clearUrl); ?>" class="btn btn-outline-secondary btn-sm" title="Limpar filtros" aria-label="Limpar filtros">
                                <i class="fa-solid fa-xmark me-1"></i>Limpar
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </form>
        </div>
        <?php
    }
}
