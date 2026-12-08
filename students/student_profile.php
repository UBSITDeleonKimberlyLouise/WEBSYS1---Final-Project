<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/student_context.php';

requireRole(['Student']);

$student = currentStudent($pdo);

function joinParts(array $parts, string $glue = ' '): string
{
    return implode($glue, array_filter(array_map(static fn($p) => trim((string)$p), $parts), static fn($p) => $p !== ''));
}

function addressOf(array $student, string $prefix): string
{
    return joinParts([
        $student[$prefix . '_house_no'] ?? '',
        $student[$prefix . '_street_sitio'] ?? '',
        $student[$prefix . '_barangay'] ?? '',
        $student[$prefix . '_municipality'] ?? '',
        $student[$prefix . '_province'] ?? '',
        $student[$prefix . '_zip_code'] ?? '',
    ], ', ');
}

function personName(array $student, string $prefix): string
{
    return joinParts([$student[$prefix . '_first_name'] ?? '', $student[$prefix . '_middle_name'] ?? '', $student[$prefix . '_last_name'] ?? '']);
}

$fullName = joinParts([$student['first_name'], $student['middle_name'] ?? '', $student['last_name'], $student['extension_name'] ?? '']);

$sections = [
    'Personal Information' => [
        ['LRN', $student['student_lrn']],
        ['Sex', $student['sex'] ?? ''],
        ['Birthdate', $student['birth_date'] ? date('F j, Y', strtotime($student['birth_date'])) : ''],
        ['Place of Birth', $student['place_of_birth'] ?? ''],
        ['Mother Tongue', $student['mother_tongue'] ?? ''],
        ['Religion', $student['religion'] ?? ''],
        ['4Ps Beneficiary', !empty($student['is_4ps_beneficiary']) ? 'Yes' : 'No'],
        ['Indigenous Peoples (IP) Member', !empty($student['is_ip_member']) ? 'Yes' : 'No'],
        ['Student Status', $student['student_status'] ?? ''],
    ],
    'Address' => [
        ['Current Address', addressOf($student, 'current')],
        ['Permanent Address', empty($student['permanent_same_as_current']) ? addressOf($student, 'permanent') : 'Same as current address'],
    ],
    'Parent / Guardian' => [
        ["Father's Name", personName($student, 'father')],
        ["Father's Contact", $student['father_contact_number'] ?? ''],
        ["Mother's Maiden Name", personName($student, 'mother_maiden')],
        ["Mother's Contact", $student['mother_contact_number'] ?? ''],
        ["Guardian's Name", personName($student, 'guardian')],
        ["Guardian's Contact", $student['guardian_contact_number'] ?? ''],
    ],
];

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>My Profile</h1>
        <p>Your information on record. Ask the Registrar to correct any details.</p>
    </div>
</div>

<div class="card p-4 mb-3">
    <div class="d-flex align-items-center gap-3">
        <div class="brand-mark rounded-circle" style="width:58px;height:58px;font-size:25px" aria-hidden="true">
            <?= e(strtoupper(substr($student['first_name'] ?: 'S', 0, 1))) ?>
        </div>
        <div>
            <h4 class="mb-1"><?= e($fullName) ?></h4>
            <div class="small-note">Student · LRN <?= e($student['student_lrn']) ?></div>
        </div>
    </div>
</div>

<?php foreach ($sections as $title => $fields): ?>
    <div class="card p-4 mb-3">
        <h5 class="mb-3"><?= e($title) ?></h5>
        <div class="row g-3">
            <?php foreach ($fields as [$label, $value]): ?>
                <div class="<?= $title === 'Address' ? 'col-12' : 'col-md-6 col-xl-4' ?>">
                    <span class="small-note"><?= e($label) ?></span>
                    <div><?= e(trim((string)$value) !== '' ? (string)$value : '—') ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endforeach; ?>

<?php require 'includes/footer.php'; ?>
