<?php

const PH_ADDRESS_DIR = __DIR__ . '/../assets/ph/';
const ADDRESS_PARTS = ['house_no', 'street_sitio', 'barangay', 'municipality', 'province', 'zip_code'];

function phProvinces(): array
{
    static $provinces = null;
    $provinces ??= json_decode((string)file_get_contents(PH_ADDRESS_DIR . 'provinces.json'), true) ?: [];

    return $provinces;
}

function phProvinceCode(string $name): ?string
{
    foreach (phProvinces() as $province) {
        if ($province['name'] === $name) {
            return $province['code'];
        }
    }

    return null;
}

function phCities(?string $provinceCode): array
{
    static $cache = [];

    if ($provinceCode === null || !preg_match('/^[A-Z0-9]{3}$/', $provinceCode)) {
        return [];
    }
    if (!isset($cache[$provinceCode])) {
        $file = PH_ADDRESS_DIR . $provinceCode . '.json';
        $data = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
        $cache[$provinceCode] = array_column($data['cities'] ?? [], 'barangays', 'name');
    }

    return $cache[$provinceCode];
}

function phAddressProblem(string $province, string $city, string $barangay, string $label): ?string
{
    $cities = phCities(phProvinceCode($province));

    if (!$cities) {
        return 'Choose the province for the ' . $label . '.';
    }
    if (!isset($cities[$city])) {
        return 'Choose the municipality or city for the ' . $label . '.';
    }
    if (!in_array($barangay, $cities[$city], true)) {
        return 'Choose the barangay for the ' . $label . '.';
    }

    return null;
}

function addressValues(array $source, string $prefix): array
{
    $values = [];
    foreach (ADDRESS_PARTS as $part) {
        $values[$part] = trim((string)($source[$prefix . $part] ?? ''));
    }

    return $values;
}

function addressFromInput(array $input, string $prefix, string $label, bool $required = true, ?array $stored = null): array
{
    $address = addressValues($input, $prefix);

    if (mb_strlen($address['house_no']) > 60 || mb_strlen($address['street_sitio']) > 120) {
        throw new InvalidArgumentException('The house number or street of the ' . $label . ' is too long.');
    }
    if ($address['zip_code'] !== '' && !preg_match('/^[0-9]{4}$/', $address['zip_code'])) {
        throw new InvalidArgumentException('The ZIP code of the ' . $label . ' must be 4 digits.');
    }

    $place = [$address['province'], $address['municipality'], $address['barangay']];
    $unchanged = $stored !== null && $place === [$stored['province'], $stored['municipality'], $stored['barangay']];
    $blank = implode('', $place) === '';

    if (!$unchanged && ($required || !$blank)) {
        $problem = phAddressProblem($address['province'], $address['municipality'], $address['barangay'], $label);
        if ($problem !== null) {
            throw new InvalidArgumentException($problem);
        }
    }

    return $address;
}

function addressColumns(array $address, string $prefix): array
{
    $columns = [];
    foreach (ADDRESS_PARTS as $part) {
        $columns[$prefix . $part] = ($address[$part] ?? '') !== '' ? $address[$part] : null;
    }

    return $columns;
}

function formatAddress(array $address): string
{
    $parts = array_filter([
        $address['house_no'] ?? '',
        $address['street_sitio'] ?? '',
        $address['barangay'] ?? '',
        $address['municipality'] ?? '',
        $address['province'] ?? '',
    ], static fn($part) => trim((string)$part) !== '');

    $text = implode(', ', $parts);
    if (!empty($address['zip_code'])) {
        $text .= ' ' . $address['zip_code'];
    }

    return $text;
}

function phOptions(array $names, string $selected, string $placeholder): string
{
    $html = '<option value="">' . e($placeholder) . '</option>';
    if ($selected !== '' && !in_array($selected, $names, true)) {
        $html .= '<option value="' . e($selected) . '" selected>' . e($selected) . '</option>';
    }
    foreach ($names as $name) {
        $html .= '<option value="' . e($name) . '"' . ($name === $selected ? ' selected' : '') . '>' . e($name) . '</option>';
    }

    return $html;
}

function renderAddressFields(string $prefix, array $values, bool $required = true, string $idPrefix = ''): void
{
    $id = static fn(string $part): string => e($idPrefix . $prefix . $part);
    $name = static fn(string $part): string => e($prefix . $part);
    $value = static fn(string $part): string => e((string)($values[$prefix . $part] ?? ''));
    $req = $required ? ' required' : '';
    $mark = $required ? ' *' : '';

    $province = (string)($values[$prefix . 'province'] ?? '');
    $city = (string)($values[$prefix . 'municipality'] ?? '');
    $barangay = (string)($values[$prefix . 'barangay'] ?? '');
    $cities = phCities(phProvinceCode($province));

    $provinceOptions = '<option value="">Select province</option>';
    $known = false;
    foreach (phProvinces() as $p) {
        $selected = $p['name'] === $province;
        $known = $known || $selected;
        $provinceOptions .= '<option value="' . e($p['name']) . '" data-code="' . e($p['code']) . '"' . ($selected ? ' selected' : '') . '>' . e($p['name']) . '</option>';
    }
    if ($province !== '' && !$known) {
        $provinceOptions .= '<option value="' . e($province) . '" selected>' . e($province) . '</option>';
    }
    ?>
    <div class="row g-3" data-ph-address>
        <div class="col-md-4">
            <label class="form-label" for="<?= $id('house_no') ?>">House / Building No.</label>
            <input class="form-control" id="<?= $id('house_no') ?>" name="<?= $name('house_no') ?>" maxlength="60" value="<?= $value('house_no') ?>">
        </div>
        <div class="col-md-8">
            <label class="form-label" for="<?= $id('street_sitio') ?>">Street / Sitio / Purok</label>
            <input class="form-control" id="<?= $id('street_sitio') ?>" name="<?= $name('street_sitio') ?>" maxlength="120" value="<?= $value('street_sitio') ?>">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="<?= $id('province') ?>">Province<?= $mark ?></label>
            <select class="form-select" id="<?= $id('province') ?>" name="<?= $name('province') ?>" data-ph="province"<?= $req ?>><?= $provinceOptions ?></select>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="<?= $id('municipality') ?>">Municipality / City<?= $mark ?></label>
            <select class="form-select" id="<?= $id('municipality') ?>" name="<?= $name('municipality') ?>" data-ph="city"<?= $req ?>>
                <?= phOptions(array_keys($cities), $city, 'Select municipality / city') ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="<?= $id('barangay') ?>">Barangay<?= $mark ?></label>
            <select class="form-select" id="<?= $id('barangay') ?>" name="<?= $name('barangay') ?>" data-ph="barangay"<?= $req ?>>
                <?= phOptions($cities[$city] ?? [], $barangay, 'Select barangay') ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="<?= $id('zip_code') ?>">ZIP Code</label>
            <input class="form-control" id="<?= $id('zip_code') ?>" name="<?= $name('zip_code') ?>" maxlength="4" pattern="[0-9]{4}" inputmode="numeric" value="<?= $value('zip_code') ?>">
        </div>
    </div>
    <?php
}

function renderStudentAddresses(array $values, bool $required = true, string $idPrefix = ''): void
{
    $same = (string)($values['permanent_same_as_current'] ?? '1') !== '0';
    $target = e($idPrefix . 'permanent-address');
    ?>
    <h5 class="mt-4">Current Address</h5>
    <?php renderAddressFields('current_', $values, $required, $idPrefix); ?>

    <h5 class="mt-4">Permanent Address</h5>
    <div class="form-check">
        <input type="hidden" name="permanent_same_as_current" value="0">
        <input class="form-check-input" type="checkbox" id="<?= e($idPrefix) ?>permanent_same_as_current" name="permanent_same_as_current" value="1"
               data-same-as="<?= $target ?>" <?= $same ? 'checked' : '' ?>>
        <label class="form-check-label" for="<?= e($idPrefix) ?>permanent_same_as_current">Same as current address</label>
    </div>
    <div class="mt-2" id="<?= $target ?>">
        <?php renderAddressFields('permanent_', $values, $required, $idPrefix); ?>
    </div>
    <?php
}

function studentAddressColumns(array $input, bool $required = true, ?array $stored = null): array
{
    $storedCurrent = $stored ? addressValues($stored, 'current_') : null;
    $storedPermanent = $stored ? addressValues($stored, 'permanent_') : null;

    $current = addressFromInput($input, 'current_', 'current address', $required, $storedCurrent);
    $same = (string)($input['permanent_same_as_current'] ?? '1') !== '0';
    $permanent = $same ? $current : addressFromInput($input, 'permanent_', 'permanent address', $required, $storedPermanent);

    return addressColumns($current, 'current_')
        + addressColumns($permanent, 'permanent_')
        + ['permanent_same_as_current' => $same ? 1 : 0];
}
