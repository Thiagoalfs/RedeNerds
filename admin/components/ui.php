<?php
declare(strict_types=1);

/**
 * Helpers base e ponto de entrada da biblioteca de componentes do Painel Admin.
 */

if (!function_exists('adminEsc')) {
    function adminEsc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('adminBuildAttrs')) {
    function adminBuildAttrs(array $attrs): string
    {
        if (empty($attrs)) {
            return '';
        }

        $parts = [];
        foreach ($attrs as $key => $val) {
            if (!is_string($key) || $val === null || $val === false) {
                continue;
            }

            $safeKey = preg_replace('/[^A-Za-z0-9_:\-]/', '', trim($key)) ?? '';
            if ($safeKey === '') {
                continue;
            }

            if ($val === true) {
                $parts[] = adminEsc($safeKey);
                continue;
            }

            if (is_array($val) || is_object($val)) {
                continue;
            }

            $parts[] = adminEsc($safeKey) . '="' . adminEsc((string)$val) . '"';
        }

        return empty($parts) ? '' : ' ' . implode(' ', $parts);
    }
}

require_once __DIR__ . '/buttons.php';
require_once __DIR__ . '/badges.php';
require_once __DIR__ . '/page_header.php';
require_once __DIR__ . '/table.php';
require_once __DIR__ . '/filter_bar.php';
require_once __DIR__ . '/sidebar.php';
require_once __DIR__ . '/topbar.php';
