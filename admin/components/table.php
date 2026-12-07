<?php
declare(strict_types=1);

if (!function_exists('adminEsc')) {
    require_once __DIR__ . '/ui.php';
}

if (!function_exists('adminTableCardStart')) {
    function adminTableCardStart(array $opts): void
    {
        $cardClass = trim((string)($opts['card_class'] ?? 'admin-card'));
        if ($cardClass === '') {
            $cardClass = 'admin-card';
        }
        if (!str_contains(' ' . $cardClass . ' ', ' admin-table-section ')) {
            $cardClass .= ' admin-table-section';
        }
        $cardId = trim((string)($opts['card_id'] ?? ''));

        $headerTitle = trim((string)($opts['header_title'] ?? ''));
        $headerIcon = trim((string)($opts['header_icon'] ?? ''));
        $headerRightHtml = (string)($opts['header_right_html'] ?? '');

        $tableId = trim((string)($opts['table_id'] ?? ''));
        $tableClass = trim((string)($opts['table_class'] ?? 'table table-admin align-middle mb-0'));
        if ($tableClass === '') {
            $tableClass = 'table table-admin align-middle mb-0';
        }
        $tbodyId = trim((string)($opts['tbody_id'] ?? ''));
        $columns = is_array($opts['columns'] ?? null) ? $opts['columns'] : [];

        $cardAttrs = ['class' => $cardClass];
        if ($cardId !== '') {
            $cardAttrs['id'] = $cardId;
        }

        $tableAttrs = ['class' => $tableClass];
        if ($tableId !== '') {
            $tableAttrs['id'] = $tableId;
        }

        $tbodyAttrs = [];
        if ($tbodyId !== '') {
            $tbodyAttrs['id'] = $tbodyId;
        }
        ?>
        <div<?php echo adminBuildAttrs($cardAttrs); ?>>
            <?php if ($headerTitle !== '' || $headerRightHtml !== ''): ?>
                <div class="admin-card-header d-flex align-items-center justify-content-between">
                    <h6 class="admin-card-title mb-0">
                        <?php if ($headerIcon !== ''): ?>
                            <i class="<?php echo adminEsc($headerIcon); ?>"></i>
                        <?php endif; ?>
                        <?php echo adminEsc($headerTitle); ?>
                    </h6>
                    <?php if ($headerRightHtml !== ''): ?>
                        <?php echo $headerRightHtml; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table<?php echo adminBuildAttrs($tableAttrs); ?>>
                        <thead>
                            <tr>
                                <?php foreach ($columns as $col):
                                    if (is_string($col)): ?>
                                        <th><?php echo adminEsc($col); ?></th>
                                    <?php elseif (is_array($col)):
                                        $thAttrs = is_array($col['attrs'] ?? null) ? $col['attrs'] : [];
                                        if (!empty($col['class'])) {
                                            $thAttrs['class'] = trim((string)($thAttrs['class'] ?? '') . ' ' . (string)$col['class']);
                                        }
                                        if (!empty($col['style'])) {
                                            $thAttrs['style'] = (string)$col['style'];
                                        }
                                        ?>
                                        <th<?php echo adminBuildAttrs($thAttrs); ?>><?php echo adminEsc((string)($col['label'] ?? '')); ?></th>
                                    <?php endif;
                                endforeach; ?>
                            </tr>
                        </thead>
                        <tbody<?php echo adminBuildAttrs($tbodyAttrs); ?>>
        <?php
    }
}

if (!function_exists('adminTableCardEnd')) {
    function adminTableCardEnd(?array $pagination = null): void
    {
        ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php
            if ($pagination !== null) {
                if (!function_exists('renderPaginacaoAdmin')) {
                    require_once __DIR__ . '/../includes/paginacao.php';
                }
                $page = (int)($pagination['page'] ?? 1);
                $totalPages = (int)($pagination['total_pages'] ?? 1);
                $params = is_array($pagination['params'] ?? null) ? $pagination['params'] : [];
                renderPaginacaoAdmin($page, $totalPages, $params);
            }
            ?>
        </div>
        <?php
    }
}

if (!function_exists('adminEmptyRow')) {
    function adminEmptyRow(
        int $colspan,
        string $title,
        string $desc = '',
        string $icon = 'fa-solid fa-inbox',
        string $rowId = '',
        string $actionHtml = '',
        string $rowClass = 'empty-row'
    ): void {
        $trAttrs = [];
        if (trim($rowClass) !== '') {
            $trAttrs['class'] = trim($rowClass);
        }
        if (trim($rowId) !== '') {
            $trAttrs['id'] = trim($rowId);
        }
        ?>
        <tr<?php echo adminBuildAttrs($trAttrs); ?>>
            <td colspan="<?php echo max(1, $colspan); ?>" class="text-center py-4">
                <div class="admin-empty-state py-3">
                    <?php if (trim($icon) !== ''): ?>
                        <div class="empty-icon"><i class="<?php echo adminEsc(trim($icon)); ?>"></i></div>
                    <?php endif; ?>
                    <h6 class="empty-title"><?php echo adminEsc($title); ?></h6>
                    <?php if ($desc !== ''): ?>
                        <p class="empty-desc"><?php echo adminEsc($desc); ?></p>
                    <?php endif; ?>
                    <?php if ($actionHtml !== ''): ?>
                        <?php echo $actionHtml; ?>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
        <?php
    }
}
