<?php

function isPrintView(): bool
{
    return ($_GET['print_view'] ?? '') === '1';
}

function isPrintFrame(): bool
{
    return isPrintView() && ($_GET['print_frame'] ?? '') === '1';
}

function printViewUrl(array $changes = []): string
{
    $query = array_merge($_GET, $changes, ['print_view' => '1']);
    $query = array_filter($query, static fn($v) => $v !== null && $v !== '');

    return basename((string)parse_url($_SERVER['REQUEST_URI'] ?? $_SERVER['PHP_SELF'], PHP_URL_PATH)) . '?' . http_build_query($query);
}

function printButton(string $label = 'Print', string $class = 'btn btn-outline-primary print-action', array $changes = []): void
{
    if (isPrintView()) {
        return;
    }
    echo '<a class="' . e($class) . '" href="' . e(printViewUrl($changes)) . '" target="_blank" rel="noopener" data-print-preview>' . e($label) . '</a>';
}
