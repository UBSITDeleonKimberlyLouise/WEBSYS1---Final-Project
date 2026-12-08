<<<<<<< HEAD
=======

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
<<<<<<< HEAD
require_once 'includes/flash.php';
require_once 'includes/ph_address.php';

requireRole(['School Registrar', 'System Administrator']);

const STUDENT_STATUSES = ['Active', 'Transferred', 'Dropped', 'Graduated', 'Inactive'];
const STUDENT_FLAGS = ['is_4ps_beneficiary', 'is_ip_member'];
const STUDENT_REQUIRED = ['first_name', 'last_name', 'sex', 'birth_date', 'student_status'];

=======

requireRole(['School Registrar', 'System Administrator']);

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
$fields = [
    'first_name' => 'First Name',
    'middle_name' => 'Middle Name',
    'last_name' => 'Last Name',
    'extension_name' => 'Extension Name',
    'sex' => 'Sex',
    'birth_date' => 'Birthdate',
    'student_status' => 'Student Status',
<<<<<<< HEAD
    'is_4ps_beneficiary' => '4Ps Beneficiary',
    'is_ip_member' => 'IP Member',
=======
    'current_house_no' => 'House No.',
    'current_street_sitio' => 'Street / Sitio',
    'current_barangay' => 'Barangay',
    'current_municipality' => 'Municipality',
    'current_province' => 'Province',
    'current_zip_code' => 'ZIP Code',
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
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
<<<<<<< HEAD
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
}

$lrn = trim((string)($_GET['lrn'] ?? $_POST['student_lrn'] ?? ''));
$error = '';
=======
    'guardian_contact_number' => 'Guardian Contact'
];

$lrn = trim((string)($_POST['search_lrn'] ?? $_POST['student_lrn'] ?? ''));
$msg = '';
$err = '';
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
$student = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    try {
<<<<<<< HEAD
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

=======
        if (($_POST['student_action'] ?? '') !== 'save') {
            // Search only: no record update.
        } else {
            if (!preg_match('/^[0-9]{12}$/', $lrn)) {
                throw new Exception('Invalid LRN.');
            }

            $data = [];

            foreach ($fields as $key => $label) {
                $data[$key] = trim((string)($_POST[$key] ?? ''));
            }

            if ($data['first_name'] === '' || $data['last_name'] === '') {
                throw new Exception('First and last names are required.');
            }

            if (!in_array($data['sex'], ['Male', 'Female'], true)) {
                throw new Exception('Choose a valid sex.');
            }

            if (!in_array($data['student_status'], ['Active', 'Transferred', 'Dropped', 'Graduated', 'Inactive'], true)) {
                throw new Exception('Invalid student status.');
            }

            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $data['birth_date']);

            if (!$date || $date->format('Y-m-d') !== $data['birth_date']) {
                throw new Exception('Invalid birthdate.');
            }

            foreach ($data as $key => $value) {
                if (
                    !in_array($key, ['first_name', 'last_name', 'sex', 'birth_date', 'student_status'], true)
                    && $value === ''
                ) {
                    $data[$key] = null;
                }
            }

            $sets = implode(',', array_map(
                static fn($key) => "`$key`=?",
                array_keys($data)
            ));

            $stmt = $pdo->prepare("UPDATE students SET $sets WHERE student_lrn=?");
            $stmt->execute([...array_values($data), $lrn]);

            if (!$stmt->rowCount()) {
                $q = $pdo->prepare('SELECT 1 FROM students WHERE student_lrn=?');
                $q->execute([$lrn]);

                if (!$q->fetchColumn()) {
                    throw new Exception('Student not found.');
                }
            }

            $msg = 'Student information saved.';
        }
    } catch (Throwable $e) {
        $err = $e instanceof PDOException
            ? 'Unable to save student details.'
            : ' ' . $e->getMessage();

        error_log('Student edit: ' . $e->getMessage());
    }
}

if (preg_match('/^[0-9]{12}$/', $lrn)) {
    $q = $pdo->prepare('SELECT * FROM students WHERE student_lrn=?');
    $q->execute([$lrn]);
    $student = $q->fetch(PDO::FETCH_ASSOC);
}

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Student Management</h1>
<<<<<<< HEAD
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
=======
        <p>Admin and Registrar can update student and parent/guardian details.</p>
    </div>
</div>

<?php if ($msg): ?>
    <div class="alert alert-success"><?= e($msg) ?></div>
<?php endif; ?>

<?php if ($err): ?>
    <div class="alert alert-danger"><?= e($err) ?></div>
<?php endif; ?>

<div class="card p-3 mb-3">
    <form method="post" class="d-flex gap-2">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

        <input
            class="form-control"
            name="search_lrn"
            value="<?= e($lrn) ?>"
            placeholder="Enter 12-digit student LRN"
            pattern="[0-9]{12}"
            required
        >

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        <button class="btn btn-primary">Search</button>
    </form>
</div>

<?php if ($lrn !== '' && !$student): ?>
    <div class="alert alert-warning">No matching student record found.</div>
<?php endif; ?>

<?php if ($student): ?>
    <div class="card p-4">
<<<<<<< HEAD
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
=======
        <h5>
            <?= e($student['last_name'] . ', ' . $student['first_name']) ?>
            — <?= e($lrn) ?>
        </h5>

        <form method="post">
            <input type="hidden" name="student_action" value="save">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="student_lrn" value="<?= e($lrn) ?>">

            <div class="row g-3">
                <?php foreach ($fields as $key => $label): ?>
                    <div class="col-md-4">
                        <label class="form-label"><?= e($label) ?></label>

                        <?php if ($key === 'sex' || $key === 'student_status'): ?>
                            <select class="form-select" name="<?= e($key) ?>">
                                <?php foreach (
                                    ($key === 'sex'
                                        ? ['Male', 'Female']
                                        : ['Active', 'Transferred', 'Dropped', 'Graduated', 'Inactive']
                                    ) as $v
                                ): ?>
                                    <option
                                        value="<?= e($v) ?>"
                                        <?= ($student[$key] ?? '') === $v ? 'selected' : '' ?>
                                    >
                                        <?= e($v) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input
                                class="form-control"
                                name="<?= e($key) ?>"
                                value="<?= e($student[$key] ?? '') ?>"
                                <?= $key === 'birth_date' ? 'type="date"' : '' ?>
                                <?= in_array($key, ['first_name', 'last_name', 'birth_date'], true) ? 'required' : '' ?>
                            >
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

            <button class="btn btn-primary mt-3">Save Changes</button>
        </form>
    </div>
<?php endif; ?>

<<<<<<< HEAD
<script src="../assets/ph-address.js"></script>
=======
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<?php require 'includes/footer.php'; ?>
