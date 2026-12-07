<?php
declare(strict_types=1);

if (!function_exists('adminEsc')) {
    require_once __DIR__ . '/ui.php';
}

if (!function_exists('adminStatusBadge')) {
    function adminStatusBadge(string $variant, string $label, ?string $icon = null, ?string $title = null, string $extraClass = ''): string
    {
        $classes = ['badge-status'];
        if (trim($variant) !== '') {
            $classes[] = trim($variant);
        }
        if (trim($extraClass) !== '') {
            $classes[] = trim($extraClass);
        }

        $attrs = ['class' => implode(' ', $classes)];
        if ($title !== null && $title !== '') {
            $attrs['title'] = $title;
        }

        $iconHtml = '';
        if ($icon !== null && trim($icon) !== '') {
            $iconHtml = '<i class="' . adminEsc(trim($icon)) . '"></i> ';
        }

        return '<span' . adminBuildAttrs($attrs) . '>' . $iconHtml . adminEsc($label) . '</span>';
    }
}

if (!function_exists('adminServerBadge')) {
    function adminServerBadge(?array $servidor, string $fallbackLabel = 'Todos os Servidores', string $fallbackIcon = 'fa-solid fa-globe text-primary'): string
    {
        $nome = '';
        if (is_array($servidor)) {
            $nome = trim((string)($servidor['servername'] ?? $servidor['nome'] ?? $servidor['label'] ?? ''));
        }

        if ($nome === '') {
            $iconHtml = '';
            $iconTrimmed = trim($fallbackIcon);
            if ($iconTrimmed !== '') {
                $iconClass = preg_match('/(?:^|\s)me-/', $iconTrimmed) ? $iconTrimmed : ($iconTrimmed . ' me-1');
                $iconHtml = '<i class="' . adminEsc($iconClass) . '"></i> ';
            }
            return '<span class="badge bg-secondary-subtle text-body border">' . $iconHtml . adminEsc($fallbackLabel) . '</span>';
        }

        $cor = trim((string)($servidor['themecolor'] ?? '#6366f1'));
        if (!preg_match('/^#[0-9A-Fa-f]{3,8}$/', $cor)) {
            $cor = '#6366f1';
        }

        $iconClass = 'fa-solid fa-server';
        if (!empty($servidor['icon']) && is_string($servidor['icon']) && str_contains($servidor['icon'], 'fa-')) {
            $iconClass = trim($servidor['icon']);
        }
        if (!preg_match('/(?:^|\s)me-/', $iconClass)) {
            $iconClass .= ' me-1';
        }

        return '<span class="badge" style="background-color: ' . adminEsc($cor) . '; color: #fff; font-weight: 600; text-shadow: 0 1px 2px rgba(0,0,0,0.3);">'
            . '<i class="' . adminEsc($iconClass) . '"></i> ' . adminEsc($nome)
            . '</span>';
    }
}
