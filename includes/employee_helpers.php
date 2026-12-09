<?php
require_once __DIR__ . '/ph_address.php';

const OFFICE_ROLES = [
    'School Head'              => 'Views and monitors enrollment, records, teachers and reports. Does not encode enrollment.',
    'School Registrar'         => 'Reviews registrations, assigns grade levels, verifies requirements and manages student records.',
    'Administrative Officer'   => 'Administrative staff. Dashboard totals and announcements only.',
    'Administrative Assistant' => 'Administrative staff. Dashboard totals and announcements only.',
    'Guidance Counselor'       => 'Guidance interviews and guidance records.',
    'Clinic Personnel'         => 'Student emergency contacts and health information.',
    'Scholarship Coordinator'  => 'Scholarship programs, applications, monitoring of scholars and scholarship reports.',
];

const TEACHER_ROLE_HELP = 'Teaches subjects and encodes grades. Becomes a Teacher Adviser automatically when assigned an advisory section in Sections & Teachers.';

function roleLabel(string $role): string
{
    return match ($role) {
        'Subject Teacher' => 'Teacher',
        'Teacher Adviser' => 'Teacher (Adviser)',
        default           => $role,
    };
}

function validPhoneNumber(string $number): bool
{
    return (bool)preg_match('/^[0-9+()\-\s]{7,20}$/', $number);
}

function employeeProfileFromInput(array $input, ?array $stored = null): array
{
    $text = static fn(string $key): string => trim((string)($input[$key] ?? ''));

    $profile = [
        'first_name'                     => $text('first_name'),
        'middle_name'                    => $text('middle_name'),
        'last_name'                      => $text('last_name'),
        'contact_number'                 => $text('contact_number'),
        'email'                          => $text('email'),
        'emergency_contact_name'         => $text('emergency_contact_name'),
        'emergency_contact_relationship' => $text('emergency_contact_relationship'),
        'emergency_contact_number'       => $text('emergency_contact_number'),
    ];

    if ($profile['first_name'] === '' || $profile['last_name'] === '') {
        throw new InvalidArgumentException('Enter the first and last name.');
    }
    foreach (['first_name', 'middle_name', 'last_name', 'emergency_contact_relationship'] as $key) {
        if (mb_strlen($profile[$key]) > 60) {
            throw new InvalidArgumentException('One of the names is too long.');
        }
    }
    if (!validPhoneNumber($profile['contact_number'])) {
        throw new InvalidArgumentException('Enter a valid contact number.');
    }
    if (!filter_var($profile['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($profile['email']) > 120) {
        throw new InvalidArgumentException('Enter a valid email address.');
    }
    if ($profile['emergency_contact_name'] === '' || mb_strlen($profile['emergency_contact_name']) > 120
        || $profile['emergency_contact_relationship'] === '' || !validPhoneNumber($profile['emergency_contact_number'])) {
        throw new InvalidArgumentException('Enter the emergency contact person, their relationship and a valid contact number.');
    }

    $address = addressFromInput($input, '', 'address', true, $stored ? addressValues($stored, '') : null);

    foreach ($profile as $key => $value) {
        $profile[$key] = $value !== '' ? $value : null;
    }

    return $profile + addressColumns($address, '') + ['address' => formatAddress($address) ?: ($stored['address'] ?? null)];
}

function renderEmployeeProfileFields(array $values, string $idPrefix, bool $withNames = true): void
{
    $field = static function (string $key, string $label, string $col, bool $required, string $extra = '') use ($values, $idPrefix): void {
        echo '<div class="' . $col . '">'
            . '<label class="form-label" for="' . e($idPrefix . $key) . '">' . e($label) . ($required ? ' *' : '') . '</label>'
            . '<input class="form-control" id="' . e($idPrefix . $key) . '" name="' . e($key) . '" value="' . e((string)($values[$key] ?? '')) . '"'
            . ($required ? ' required' : '') . ' ' . $extra . '></div>';
    };
    ?>
    <div class="row g-3">
        <?php
        if ($withNames) {
            $field('first_name', 'First Name', 'col-md-4', true, 'maxlength="60"');
            $field('middle_name', 'Middle Name', 'col-md-4', false, 'maxlength="60"');
            $field('last_name', 'Last Name', 'col-md-4', true, 'maxlength="60"');
        }
        $field('contact_number', 'Contact Number', 'col-md-4', true, 'type="tel" maxlength="20" placeholder="09XXXXXXXXX"');
        $field('email', 'Email Address', 'col-md-8', true, 'type="email" maxlength="120"');
        ?>
    </div>

    <h6 class="text-muted mt-4">Address</h6>
    <?php if (empty($values['province']) && !empty($values['address'])): ?>
        <p class="small text-muted mb-2">Address on file: <?= e($values['address']) ?>. Choose the province, city and barangay to update it.</p>
    <?php endif; ?>
    <?php renderAddressFields('', $values, true, $idPrefix); ?>

    <h6 class="text-muted mt-4">Emergency Contact</h6>
    <div class="row g-3">
        <?php
        $field('emergency_contact_name', 'Contact Person', 'col-md-5', true, 'maxlength="120"');
        $field('emergency_contact_relationship', 'Relationship', 'col-md-3', true, 'maxlength="60" placeholder="e.g. Spouse"');
        $field('emergency_contact_number', 'Contact Number', 'col-md-4', true, 'type="tel" maxlength="20"');
        ?>
    </div>
    <?php
}
