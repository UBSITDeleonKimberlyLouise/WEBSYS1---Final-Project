<?php

function flash(string $type, string $text): void
{
    $_SESSION['page_flash'][] = [$type, $text];
}

function flashRedirect(string $url, string $type, string $text): void
{
    flash($type, $text);
    header('Location: ' . $url, true, 303);
    exit;
}

function renderFlash(): void
{
    foreach ($_SESSION['page_flash'] ?? [] as [$type, $text]) {
        echo '<div class="alert alert-' . e($type) . '">' . e($text) . '</div>';
    }
    unset($_SESSION['page_flash']);
}

function currentPageUrl(array $keep = []): string
{
    $query = array_intersect_key($_GET, array_flip($keep));
    $query = array_filter($query, static fn($v) => $v !== '' && $v !== null);
    return basename($_SERVER['PHP_SELF']) . ($query ? '?' . http_build_query($query) : '');
}
