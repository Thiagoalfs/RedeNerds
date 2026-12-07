<?php
declare(strict_types=1);

if (!function_exists('adminEsc')) {
    require_once __DIR__ . '/ui.php';
}

if (!function_exists('adminButton')) {
    function adminButton(array $opts): string
    {
        $label = (string)($opts['label'] ?? '');
        $icon = trim((string)($opts['icon'] ?? ''));
        $variant = trim((string)($opts['variant'] ?? 'primary'));
        $size = trim((string)($opts['size'] ?? 'sm'));
        $href = trim((string)($opts['href'] ?? ''));
        $type = trim((string)($opts['type'] ?? 'button'));
        $extraClass = trim((string)($opts['class'] ?? ''));
        $title = (string)($opts['title'] ?? '');
        $attrs = is_array($opts['attrs'] ?? null) ? $opts['attrs'] : [];

        if (isset($attrs['class']) && is_string($attrs['class'])) {
            $extraClass = trim($extraClass . ' ' . $attrs['class']);
            unset($attrs['class']);
        }
        unset($attrs['href'], $attrs['type']);

        if ($title !== '' && !array_key_exists('title', $attrs)) {
            $attrs['title'] = $title;
        }

        $classes = ['btn'];
        if ($size !== '') {
            $classes[] = 'btn-' . $size;
        }
        if ($variant !== '') {
            $classes[] = 'btn-' . $variant;
        }
        if ($extraClass !== '') {
            $classes[] = $extraClass;
        }
        $classAttr = implode(' ', $classes);

        $iconHtml = '';
        if ($icon !== '') {
            $iconClass = $icon;
            if ($label !== '' && !preg_match('/(?:^|\s)me-/', $iconClass)) {
                $iconClass .= ' me-1';
            }
            $iconHtml = '<i class="' . adminEsc($iconClass) . '"></i>';
        }

        $labelHtml = $label !== '' ? adminEsc($label) : '';
        $content = $iconHtml . ($iconHtml !== '' && $labelHtml !== '' ? ' ' : '') . $labelHtml;
        $attrStr = adminBuildAttrs($attrs);

        if ($href !== '') {
            return '<a href="' . adminEsc($href) . '" class="' . adminEsc($classAttr) . '"' . $attrStr . '>' . $content . '</a>';
        }

        return '<button type="' . adminEsc($type !== '' ? $type : 'button') . '" class="' . adminEsc($classAttr) . '"' . $attrStr . '>' . $content . '</button>';
    }
}

if (!function_exists('adminActionButtons')) {
    function adminActionButtons(array $actions, string $wrapClass = ''): string
    {
        $menuItems = [];

        foreach ($actions as $action) {
            if (is_string($action)) {
                if (trim($action) !== '') {
                    $menuItems[] = '<li><div class="dropdown-item-text small text-muted">' . $action . '</div></li>';
                }
                continue;
            }

            if (!is_array($action)) {
                continue;
            }

            $actionType = (string)($action['type'] ?? '');
            $attrs = is_array($action['attrs'] ?? null) ? $action['attrs'] : [];
            $extraClass = trim((string)($action['class'] ?? ''));

            if (isset($attrs['class']) && is_string($attrs['class'])) {
                $extraClass = trim($extraClass . ' ' . $attrs['class']);
                unset($attrs['class']);
            }
            unset($attrs['href'], $attrs['type']);

            if ($actionType === 'edit') {
                $label = trim((string)($action['label'] ?? ''));
                if ($label === '') {
                    $label = 'Editar';
                }
                $title = (string)($action['title'] ?? 'Editar');
                if ($title !== '' && !array_key_exists('title', $attrs)) {
                    $attrs['title'] = $title;
                }
                $icon = trim((string)($action['icon'] ?? 'fa-solid fa-pen-to-square'));
                $buttonType = trim((string)($action['button_type'] ?? 'button'));
                if ($buttonType === '') {
                    $buttonType = 'button';
                }
                $itemClass = trim('dropdown-item ' . $extraClass);
                $iconHtml = $icon !== '' ? '<i class="' . adminEsc($icon) . '"></i>' : '';

                $menuItems[] = '<li><button type="' . adminEsc($buttonType) . '" class="' . adminEsc($itemClass) . '"' . adminBuildAttrs($attrs) . '>'
                    . $iconHtml . '<span>' . adminEsc($label) . '</span></button></li>';
                continue;
            }

            if ($actionType === 'toggle') {
                $active = !empty($action['active']);
                $attrs['data-action'] = 'async-toggle';
                if (!empty($action['url'])) {
                    $attrs['data-url'] = (string)$action['url'];
                }
                if (isset($action['id']) && $action['id'] !== '') {
                    $attrs['data-id'] = (string)$action['id'];
                }
                if (!array_key_exists('data-estado-atual', $attrs)) {
                    $attrs['data-estado-atual'] = $active ? '1' : '0';
                }

                $labelActive = (string)($action['label_active'] ?? ($action['title_active'] ?? 'Desativar'));
                if ($labelActive === '') {
                    $labelActive = 'Desativar';
                }
                $labelInactive = (string)($action['label_inactive'] ?? ($action['title_inactive'] ?? 'Ativar'));
                if ($labelInactive === '') {
                    $labelInactive = 'Ativar';
                }
                if (!array_key_exists('data-label-active', $attrs)) {
                    $attrs['data-label-active'] = $labelActive;
                }
                if (!array_key_exists('data-label-inactive', $attrs)) {
                    $attrs['data-label-inactive'] = $labelInactive;
                }

                $label = $active ? $labelActive : $labelInactive;
                $title = (string)($action['title'] ?? ($active
                    ? ($action['title_active'] ?? $labelActive)
                    : ($action['title_inactive'] ?? $labelInactive)));
                if ($title !== '' && !array_key_exists('title', $attrs)) {
                    $attrs['title'] = $title;
                }

                $icon = trim((string)($active
                    ? ($action['icon_active'] ?? 'fa-solid fa-eye')
                    : ($action['icon_inactive'] ?? 'fa-solid fa-eye-slash')));
                $itemClass = trim('dropdown-item ' . $extraClass);
                $iconHtml = $icon !== '' ? '<i class="' . adminEsc($icon) . '"></i>' : '';

                $menuItems[] = '<li><button type="button" class="' . adminEsc($itemClass) . '"' . adminBuildAttrs($attrs) . '>'
                    . $iconHtml . '<span>' . adminEsc($label) . '</span></button></li>';
                continue;
            }

            if ($actionType === 'delete') {
                if (!empty($menuItems)) {
                    $menuItems[] = '<li><hr class="dropdown-divider"></li>';
                }

                $attrs['data-action'] = 'async-delete';
                if (!empty($action['url'])) {
                    $attrs['data-url'] = (string)$action['url'];
                }
                if (isset($action['id']) && $action['id'] !== '') {
                    $attrs['data-id'] = (string)$action['id'];
                }
                if (isset($action['name']) && (string)$action['name'] !== '') {
                    $attrs['data-name'] = (string)$action['name'];
                }
                if (isset($action['confirm']) && (string)$action['confirm'] !== '') {
                    $attrs['data-confirm'] = (string)$action['confirm'];
                }

                $label = trim((string)($action['label'] ?? ''));
                if ($label === '') {
                    $label = 'Excluir';
                }
                $title = (string)($action['title'] ?? $label);
                if ($title !== '' && !array_key_exists('title', $attrs)) {
                    $attrs['title'] = $title;
                }

                $icon = trim((string)($action['icon'] ?? 'fa-solid fa-trash'));
                $itemClass = trim('dropdown-item text-danger ' . $extraClass);
                $iconHtml = $icon !== '' ? '<i class="' . adminEsc($icon) . '"></i>' : '';

                $menuItems[] = '<li><button type="button" class="' . adminEsc($itemClass) . '"' . adminBuildAttrs($attrs) . '>'
                    . $iconHtml . '<span>' . adminEsc($label) . '</span></button></li>';
                continue;
            }

            $variant = trim((string)($action['variant'] ?? ''));
            $isDanger = $variant === 'danger' || $variant === 'outline-danger';
            $label = (string)($action['label'] ?? ($action['title'] ?? 'Ação'));
            if ($label === '') {
                $label = 'Ação';
            }
            $title = (string)($action['title'] ?? '');
            if ($title !== '' && !array_key_exists('title', $attrs)) {
                $attrs['title'] = $title;
            }

            $icon = trim((string)($action['icon'] ?? ''));
            $iconHtml = $icon !== '' ? '<i class="' . adminEsc($icon) . '"></i>' : '';
            $classes = ['dropdown-item'];
            if ($isDanger) {
                $classes[] = 'text-danger';
            }
            if ($extraClass !== '') {
                $classes[] = $extraClass;
            }
            $itemClass = implode(' ', $classes);
            $href = trim((string)($action['href'] ?? ''));

            if ($href !== '') {
                $menuItems[] = '<li><a class="' . adminEsc($itemClass) . '" href="' . adminEsc($href) . '"' . adminBuildAttrs($attrs) . '>'
                    . $iconHtml . '<span>' . adminEsc($label) . '</span></a></li>';
            } else {
                $buttonType = trim((string)($action['button_type'] ?? ''));
                if ($buttonType === '' && in_array($actionType, ['button', 'submit', 'reset'], true)) {
                    $buttonType = $actionType;
                }
                if ($buttonType === '') {
                    $buttonType = 'button';
                }
                $menuItems[] = '<li><button type="' . adminEsc($buttonType) . '" class="' . adminEsc($itemClass) . '"' . adminBuildAttrs($attrs) . '>'
                    . $iconHtml . '<span>' . adminEsc($label) . '</span></button></li>';
            }
        }

        if (empty($menuItems)) {
            return '';
        }

        $wrapperClass = trim('dropdown admin-row-actions ' . $wrapClass);

        return '<div class="' . adminEsc($wrapperClass) . '">'
            . '<button type="button" class="admin-row-actions-trigger" data-bs-toggle="dropdown" data-bs-auto-close="true" aria-expanded="false" aria-label="Ações" title="Ações">'
            . '<i class="fa-solid fa-ellipsis"></i>'
            . '</button>'
            . '<ul class="dropdown-menu dropdown-menu-end admin-row-actions-menu">'
            . implode('', $menuItems)
            . '</ul>'
            . '</div>';
    }
}
