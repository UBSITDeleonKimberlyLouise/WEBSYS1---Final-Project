<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/flash.php';
require_once 'includes/ph_address.php';
require_once 'includes/notify.php';

requireRole(['School Registrar', 'System Administrator']);

const STUDENT_STATUSES = ['Active', 'Transferred', 'Dropped', 'Graduated', 'Inactive'];
const STUDENT_FLAGS = ['is_4ps_beneficiary', 'is_ip_member'];
const STUDENT_REQUIRED = ['first_name', 'last_name', 'sex', 'birth_date', 'student_status'];

$fields = [
    'first_name' => 'First Name',
    'middle_name' => 'Middle Name',
    'last_name' => 'Last Name',
    'extension_name' => 'Extension Name',
    'sex' => 'Sex',
    'birth_date' => 'Birthdate',
    'student_status' => 'Student Status',
    'is_4ps_beneficiary' => '4Ps Beneficiary',
    'is_ip_member' => 'IP Member',
    'father_first_name' => 'Father First Name',
    'father_middle_name' => 'Father Middle Name',
    'father_last_name' => 'Father Last Name',
    'father_contact_number' => 'Father Contact',
    'mother_maiden_first_name' => 'Mother First Name',
    'mother_maiden_middle_name' => 'Mother Middle Name',
    'mother_maiden_last_name' => 'Mother Last Name',
    'mother_contact_number' => 'Mother Contact',
    'guardian_first_name' => 'Guardian First Name',
    'guardian_middle_name' => 'Guardian Middle Name',
    'guardian_last_name' => 'Guardian Last Name',
    'guardian_contact_number' => 'Guardian Contact',
];

$sectionsOfFields = [
    'Learner Information' => ['first_name', 'middle_name', 'last_name', 'extension_name', 'sex', 'birth_date', 'student_status', 'is_4ps_beneficiary', 'is_ip_member'],
    'Parents and Guardian' => [
        'father_first_name', 'father_middle_name', 'father_last_name', 'father_contact_number',
        'mother_maiden_first_name', 'mother_maiden_middle_name', 'mother_maiden_last_name', 'mother_contact_number',
        'guardian_first_name', 'guardian_middle_name', 'guardian_last_name', 'guardian_contact_number',
    ],
];

function validLrn(string $lrn): bool
{
    return (bool)preg_match('/^[0-9]{12}$/', $lrn);
}

function studentFormData(array $fields, array $input): array
{
    $data = [];
    foreach (array_keys($fields) as $key) {
        $value = trim((string)($input[$key] ?? ''));
        if (mb_strlen($value) > 150) {
            throw new InvalidArgumentException($fields[$key] . ' is too long.');
        }
        $data[$key] = $value;
    }

    if ($data['first_name'] === '' || $data['last_name'] === '') {
        throw new InvalidArgumentException('First and last names are required.');
    }
    if (!in_array($data['sex'], ['Male', 'Female'], true)) {
        throw new InvalidArgumentException('Choose a valid sex.');
    }
    if (!in_array($data['student_status'], STUDENT_STATUSES, true)) {
        throw new InvalidArgumentException('Invalid student status.');
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $data['birth_date']);
    if (!$date || $date->format('Y-m-d') !== $data['birth_date'] || $date > new DateTimeImmutable('today')) {
        throw new InvalidArgumentException('Enter a valid birthdate.');
    }

    foreach (STUDENT_FLAGS as $flag) {
        if (!in_array($data[$flag], ['0', '1'], true)) {
            throw new InvalidArgumentException('Choose Yes or No for 4Ps and IP membership.');
        }
        $data[$flag] = (int)$data[$flag];
    }

    foreach ($data as $key => $value) {
        if ($value === '' && !in_array($key, STUDENT_REQUIRED, true)) {
            $data[$key] = null;
        }
    }

    return $data;
}

function saveStudent(PDO $pdo, string $lrn, array $data, array $input): void
{
    $exists = $pdo->prepare('SELECT * FROM students WHERE student_lrn = ?');
    $exists->execute([$lrn]);
    $stored = $exists->fetch(PDO::FETCH_ASSOC);
    if (!$stored) {
        throw new InvalidArgumentException('Student not found.');
    }

    $data += studentAddressColumns($input, true, $stored);

    $sets = implode(', ', array_map(static fn($key) => "`$key` = ?", array_keys($data)));
    $pdo->prepare("UPDATE students SET $sets WHERE student_lrn = ?")
        ->execute([...array_values($data), $lrn]);

    if (isset($data['is_4ps_beneficiary']) && (int)$data['is_4ps_beneficiary'] === 1 && (int)$stored['is_4ps_beneficiary'] === 0) {
        notifyScholarshipApproved($pdo, $lrn);
    }
}

$lrn = trim((string)($_GET['lrn'] ?? $_POST['student_lrn'] ?? ''));
$error = '';
$student = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    try {
        if (!validLrn($lrn)) {
            throw new InvalidArgumentException('Invalid LRN.');
        }
        saveStudent($pdo, $lrn, studentFormData($fields, $_POST), $_POST);
        flashRedirect('student_management.php?lrn=' . urlencode($lrn), 'success', 'Student information saved.');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (PDOException $e) {
        error_log('Student edit: ' . $e->getMessage());
        $error = 'Unable to save student details.';
    }
}

if (validLrn($lrn)) {
    $q = $pdo->prepare('SELECT * FROM students WHERE student_lrn = ?');
    $q->execute([$lrn]);
    $student = $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

$values = $student && $error !== '' ? array_merge($student, $_POST) : $student;

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Student Management</h1>
        <p>Update student and parent or guardian details.</p>
    </div>
</div>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="card p-3 mb-3">
    <form method="get" class="d-flex gap-2">
        <input
            class="form-control"
            name="lrn"
            value="<?= e($lrn) ?>"
            placeholder="Enter 12-digit student LRN"
            inputmode="numeric"
            pattern="[0-9]{12}"
            maxlength="12"
            required
        >
        <button class="btn btn-primary">Search</button>
    </form>
</div>

<?php if ($lrn !== '' && !$student): ?>
    <div class="alert alert-warning">No matching student record found.</div>
<?php endif; ?>

<?php if ($student): ?>
    <div class="card p-4">
        <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
            <h5 class="mb-0"><?= e($student['last_name'] . ', ' . $student['first_name']) ?> — <?= e($lrn) ?></h5>
            <a class="btn btn-sm btn-outline-secondary" href="../registrar/student_masterlist.php?lrn=<?= urlencode($lrn) ?>">Back to Student Record</a>
        </div>

        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="student_lrn" value="<?= e($lrn) ?>">

            <?php foreach ($sectionsOfFields as $title => $keys): ?>
                <?php if ($title === 'Parents and Guardian'): ?>
                    <?php renderStudentAddresses($values); ?>
                <?php endif; ?>
                <h5 class="mt-4"><?= e($title) ?></h5>
                <div class="row g-3">
                    <?php foreach ($keys as $key): ?>
                        <?php $label = $fields[$key]; $value = (string)($values[$key] ?? ''); ?>
                        <div class="col-md-3">
                            <label class="form-label" for="field-<?= e($key) ?>"><?= e($label) ?></label>

                            <?php if (in_array($key, STUDENT_FLAGS, true)): ?>
                                <select class="form-select" id="field-<?= e($key) ?>" name="<?= e($key) ?>">
                                    <option value="0" <?= $value !== '1' ? 'selected' : '' ?>>No</option>
                                    <option value="1" <?= $value === '1' ? 'selected' : '' ?>>Yes</option>
                                </select>
                            <?php elseif ($key === 'sex' || $key === 'student_status'): ?>
                                <select class="form-select" id="field-<?= e($key) ?>" name="<?= e($key) ?>">
                                    <?php foreach ($key === 'sex' ? ['Male', 'Female'] : STUDENT_STATUSES as $option): ?>
                                        <option value="<?= e($option) ?>" <?= $value === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <input
                                    class="form-control"
                                    id="field-<?= e($key) ?>"
                                    name="<?= e($key) ?>"
                                    value="<?= e($value) ?>"
                                    maxlength="<?= str_ends_with($key, '_contact_number') ? 20 : 60 ?>"
                                    <?= $key === 'birth_date' ? 'type="date" max="' . date('Y-m-d') . '"' : '' ?>
                                    <?= str_ends_with($key, '_contact_number') ? 'type="tel" inputmode="tel"' : '' ?>
                                    <?= in_array($key, STUDENT_REQUIRED, true) ? 'required' : '' ?>
                                >
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>

            <button class="btn btn-primary mt-3">Save Changes</button>
        </form>
    </div>
<?php endif; ?>

<script src="../assets/ph-address.js"></script>
<?php require 'includes/footer.php'; ?>
