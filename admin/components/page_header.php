<?php
declare(strict_types=1);

if (!function_exists('adminEsc')) {
    require_once __DIR__ . '/ui.php';
}

if (!function_exists('adminPageHeader')) {
    function adminPageHeader(string $title, string $subtitleHtml = '', array $actions = []): void
    {
        ?>
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 js-page-header-promote">
            <div>
                <h4 class="fw-bold mb-1"><?php echo adminEsc($title); ?></h4>
                <?php if ($subtitleHtml !== ''): ?>
                    <p class="text-muted small mb-0"><?php echo $subtitleHtml; ?></p>
                <?php endif; ?>
            </div>
            <?php if (!empty($actions)): ?>
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <?php foreach ($actions as $action): ?>
                        <?php if (is_string($action) && $action !== ''): ?>
                            <?php echo $action; ?>
                        <?php elseif (is_array($action)): ?>
                            <?php echo adminButton($action); ?>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <script>if (window.adminPromoteHeaderToTopbar) window.adminPromoteHeaderToTopbar();</script>
        <?php
    }
}

if (!function_exists('adminFlashAlerts')) {
    function adminFlashAlerts(): void
    {
        if (isset($_GET['msg']) && !is_array($_GET['msg']) && (string)$_GET['msg'] !== ''): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?php echo adminEsc((string)$_GET['msg']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif;

        if (isset($_GET['erro']) && !is_array($_GET['erro']) && (string)$_GET['erro'] !== ''): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?php echo adminEsc((string)$_GET['erro']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif;
    }
}
