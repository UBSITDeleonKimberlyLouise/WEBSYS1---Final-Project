<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
<<<<<<< HEAD
require_once 'includes/flash.php';
require_once 'includes/ph_address.php';
require_once 'classes/StudentFiles.php';

$categories = [
    'Incoming'   => 'Incoming (new student)',
    'Transferee' => 'Transferee',
    'Returning'  => 'Returning (first time in this online system)',
    'Balik-Aral' => 'Balik-Aral (first time in this online system)',
];

$guidanceInterviewCategories = ['Incoming', 'Transferee'];

$signerRoles = ['Parent', 'Guardian', 'Student'];

$primaryContacts = ['Father', 'Mother', 'Guardian'];

$familyPeople = [
    'Father' => ['father_first_name', 'father_middle_name', 'father_last_name', 'father_contact_number'],
    'Mother' => ['mother_maiden_first_name', 'mother_maiden_middle_name', 'mother_maiden_last_name', 'mother_contact_number'],
    'Guardian' => ['guardian_first_name', 'guardian_middle_name', 'guardian_last_name', 'guardian_contact_number'],
];

$maxUploadBytes = 5 * 1024 * 1024;
$allowedMimes   = ['image/jpeg', 'image/png', 'application/pdf'];

function isRequiredDocument(string $type): bool
{
    return preg_match('/sf\s*-?\s*9|report\s*card|form\s*138|birth\s*cert|psa/i', $type) === 1;
}

function formValue(string $name): string
{
    return is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';
}

function isChecked(string $name, bool $default = false): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST' ? formValue($name) === '1' : $default;
}

function validContact(string $number): bool
{
    return (bool)preg_match('/^[0-9+()\-\s]{7,20}$/', $number);
}

function personName(array $data, array $fields): string
{
    return implode(' ', array_filter([$data[$fields[0]], $data[$fields[1]], $data[$fields[2]]], static fn($v) => $v !== ''));
}

$files         = new StudentFiles($pdo);
$documentTypes = $files->types();

$error     = '';
$submitted = isset($_GET['submitted']) && !empty($_SESSION['page_flash']);
=======
require_once 'classes/StudentFiles.php';

$error = '';
$success = '';
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    try {
<<<<<<< HEAD
        $lrn = trim(formValue('student_lrn'));
=======
        $lrn = trim($_POST['student_lrn'] ?? '');
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

        if (!preg_match('/^[0-9]{12}$/', $lrn)) {
            throw new Exception('LRN must contain exactly 12 digits.');
        }

<<<<<<< HEAD
        $category = formValue('enrollment_category');

        if (!array_key_exists($category, $categories)) {
            throw new Exception('Choose a valid enrollment category.');
        }

        $requiredFields = [
            'first_name',
            'last_name',
            'birth_date',
            'sex',
            'privacy_consent_signed_by',
            'privacy_consent_signer_role',
        ];

        foreach ($requiredFields as $field) {
            if (trim(formValue($field)) === '') {
=======
        $category = $_POST['enrollment_category'] ?? '';

        if (!in_array($category, ['Incoming', 'Returning', 'Transferee', 'Balik-Aral'], true)) {
            throw new Exception('Choose a valid enrollment category.');
        }

        foreach (['first_name', 'last_name', 'birth_date', 'sex', 'parent_name', 'parent_relationship', 'parent_contact'] as $field) {
            if (trim($_POST[$field] ?? '') === '') {
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                throw new Exception('Please complete all required fields.');
            }
        }

<<<<<<< HEAD
        if (!in_array(formValue('sex'), ['Male', 'Female'], true)) {
            throw new Exception('Choose a valid sex.');
        }

        if (empty($_POST['privacy_consent'])) {
            throw new Exception('Please read and agree to the Data Privacy Consent before submitting.');
        }

        if (!in_array(formValue('privacy_consent_signer_role'), $signerRoles, true)) {
            throw new Exception('Choose who is signing the Data Privacy Consent.');
        }

=======
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        if (empty($_POST['certify'])) {
            throw new Exception('Please confirm the certification before submitting.');
        }

<<<<<<< HEAD
        $query = $pdo->prepare('SELECT COUNT(*) FROM students WHERE student_lrn = ?');
        $query->execute([$lrn]);

        if ((int)$query->fetchColumn() > 0) {
            throw new Exception(
                'This LRN already has a student record at ELTNHS, so online registration is not needed. '
                . 'Please log in to the student portal or contact the Registrar for re-enrollment.'
            );
        }

        $query = $pdo->prepare(
            "SELECT COUNT(*)
             FROM student_registration_applications
             WHERE student_lrn = ? AND application_status = 'For Verification'"
        );
        $query->execute([$lrn]);

        if ((int)$query->fetchColumn() > 0) {
            throw new Exception('There is already a registration application awaiting verification for this LRN.');
        }
=======
        if (!in_array($_POST['sex'], ['Male', 'Female'], true)) {
            throw new Exception('Choose a valid sex.');
        }

        $data = [];
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

        $fields = [
            'psa_birth_certificate_no',
            'first_name',
            'middle_name',
            'last_name',
            'extension_name',
            'birth_date',
            'sex',
            'place_of_birth',
            'religion',
            'mother_tongue',
            'is_ip_member',
            'is_4ps_beneficiary',
            'student_email',
            'student_contact_number',
            'current_house_no',
            'current_street_sitio',
            'current_barangay',
            'current_municipality',
            'current_province',
            'current_zip_code',
            'permanent_same_as_current',
            'permanent_house_no',
            'permanent_street_sitio',
            'permanent_barangay',
            'permanent_municipality',
            'permanent_province',
            'permanent_zip_code',
            'father_first_name',
            'father_middle_name',
            'father_last_name',
            'father_contact_number',
            'mother_maiden_first_name',
            'mother_maiden_middle_name',
            'mother_maiden_last_name',
            'mother_contact_number',
            'guardian_first_name',
            'guardian_middle_name',
            'guardian_last_name',
            'guardian_contact_number',
            'guardian_relationship',
<<<<<<< HEAD
=======
            'parent_name',
            'parent_relationship',
            'parent_contact',
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
            'parent_email',
            'medical_conditions',
            'current_medications',
            'special_medical_concerns',
            'emergency_contact_name',
            'emergency_contact_relationship',
            'emergency_contact_number',
            'previous_school',
            'last_grade_completed',
<<<<<<< HEAD
            'last_school_year_attended',
        ];

        $data = [];
        foreach ($fields as $field) {
            $data[$field] = formValue($field);
            if (mb_strlen($data[$field]) > 150) {
                throw new Exception('One of the answers is too long. Please shorten it.');
            }
        }

        if ($data['student_email'] !== '' && !filter_var($data['student_email'], FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Enter a valid student email address.');
        }
        if ($data['parent_email'] !== '' && !filter_var($data['parent_email'], FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Enter a valid parent or guardian email address.');
        }

        try {
            foreach (studentAddressColumns($_POST) as $column => $value) {
                $data[$column] = $value === null ? '' : (string)$value;
            }
        } catch (InvalidArgumentException $addressError) {
            throw new Exception($addressError->getMessage());
        }

        $hasGuardian = isChecked('has_guardian');
        if (!$hasGuardian) {
            foreach ([...$familyPeople['Guardian'], 'guardian_relationship'] as $field) {
                $data[$field] = '';
            }
        }

        $primary = formValue('primary_contact');
        if (!in_array($primary, $primaryContacts, true) || ($primary === 'Guardian' && !$hasGuardian)) {
            throw new Exception('Choose the primary contact person: the father, the mother, or the guardian you entered.');
        }

        $person = $familyPeople[$primary];
        $primaryName = personName($data, $person);
        if ($data[$person[0]] === '' || $data[$person[2]] === '' || !validContact($data[$person[3]])) {
            throw new Exception('Enter the first name, last name and a valid contact number of the ' . strtolower($primary) . ', who is the primary contact.');
        }
        if ($primary === 'Guardian' && $data['guardian_relationship'] === '') {
            throw new Exception("Enter the guardian's relationship to the learner.");
        }

        foreach ($familyPeople as $role => $fieldsOfPerson) {
            if ($data[$fieldsOfPerson[3]] !== '' && !validContact($data[$fieldsOfPerson[3]])) {
                throw new Exception('Check the contact number entered for the ' . strtolower($role) . '.');
            }
        }

        $data['primary_contact'] = $primary;
        $data['parent_name'] = $primaryName;
        $data['parent_relationship'] = $primary === 'Guardian' ? $data['guardian_relationship'] : $primary;
        $data['parent_contact'] = $data[$person[3]];

        if (isChecked('emergency_same_as_primary', true)) {
            $data['emergency_contact_name'] = $data['parent_name'];
            $data['emergency_contact_relationship'] = $data['parent_relationship'];
            $data['emergency_contact_number'] = $data['parent_contact'];
        } elseif ($data['emergency_contact_name'] === '' || !validContact($data['emergency_contact_number'])) {
            throw new Exception('Enter the emergency contact name and a valid contact number.');
        }

        $data['distance_learning']           = array_values(array_filter((array)($_POST['distance_learning'] ?? []), 'is_string'));
        $data['certified']                   = 1;
        $data['privacy_consent']             = 1;
        $data['privacy_consent_signed_by']   = trim(formValue('privacy_consent_signed_by'));
        $data['privacy_consent_signer_role'] = formValue('privacy_consent_signer_role');
        $data['privacy_consent_signed_at']   = date('Y-m-d H:i:s');
        $data['guidance_interview_required'] = in_array($category, $guidanceInterviewCategories, true) ? 1 : 0;

        $uploads = [];
        $finfo   = new finfo(FILEINFO_MIME_TYPE);

        foreach ($documentTypes as $i => $type) {
            $uploadError = $_FILES['docs']['error'][$i] ?? UPLOAD_ERR_NO_FILE;

            if ($uploadError === UPLOAD_ERR_NO_FILE) {
                if (isRequiredDocument($type)) {
                    throw new Exception('Please upload the ' . $type . '. It is required for registration.');
                }
                continue;
            }

            if ($uploadError !== UPLOAD_ERR_OK) {
                throw new Exception('The ' . $type . ' could not be uploaded. Please try again.');
            }

            if ($_FILES['docs']['size'][$i] > $maxUploadBytes) {
                throw new Exception('The ' . $type . ' is larger than 5 MB. Please upload a smaller file.');
            }

            if (!in_array($finfo->file($_FILES['docs']['tmp_name'][$i]), $allowedMimes, true)) {
                throw new Exception('The ' . $type . ' must be a JPG, PNG or PDF file.');
            }

            $file = [];
=======
            'last_school_year_attended'
        ];

        foreach ($fields as $field) {
            $data[$field] = trim($_POST[$field] ?? '');
        }

        $emailLabels = [
            'student_email' => 'Student email',
            'parent_email' => 'Parent / Guardian email',
        ];

        foreach ($emailLabels as $field => $label) {
            $value = $data[$field];
            if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                throw new Exception($label . ' must be a valid email address.');
            }
        }

        $contactLabels = [
            'parent_contact' => 'Parent / Guardian contact number',
            'student_contact_number' => 'Student contact number',
            'father_contact_number' => 'Father contact number',
            'mother_contact_number' => 'Mother contact number',
            'guardian_contact_number' => 'Guardian contact number',
            'emergency_contact_number' => 'Emergency contact number',
        ];

        foreach ($contactLabels as $field => $label) {
            $value = $data[$field];
            if ($value !== '' && !preg_match('/^[0-9]{11}$/', $value)) {
                throw new Exception($label . ' must contain exactly 11 digits.');
            }
        }

        $data['distance_learning'] = $_POST['distance_learning'] ?? [];
        $data['certified'] = 1;

        $query = $pdo->prepare("
            SELECT COUNT(*)
            FROM student_registration_applications
            WHERE student_lrn = ?
        ");
        $query->execute([$lrn]);

        if ((int) $query->fetchColumn() > 0) {
            throw new Exception('This LRN is already registered in the database.');
        }

        $studentEmail = $data['student_email'];
        if ($studentEmail !== '') {
            $query = $pdo->prepare("
                SELECT COUNT(*)
                FROM student_registration_applications
                WHERE LOWER(JSON_UNQUOTE(JSON_EXTRACT(application_data, '$.student_email'))) = LOWER(?)
            ");
            $query->execute([$studentEmail]);

            if ((int) $query->fetchColumn() > 0) {
                throw new Exception('This student email is already registered in the database.');
            }
        }

        $psaBirthCertNo = $data['psa_birth_certificate_no'];
        if ($psaBirthCertNo !== '') {
            $query = $pdo->prepare("
                SELECT COUNT(*)
                FROM student_registration_applications
                WHERE JSON_UNQUOTE(JSON_EXTRACT(application_data, '$.psa_birth_certificate_no')) = ?
            ");
            $query->execute([$psaBirthCertNo]);

            if ((int) $query->fetchColumn() > 0) {
                throw new Exception('This PSA Birth Certificate No. is already registered in the database.');
            }
        }

        $query = $pdo->prepare("
            INSERT INTO student_registration_applications (
                student_lrn,
                enrollment_category,
                application_data
            ) VALUES (?, ?, ?)
        ");

        $query->execute([
            $lrn,
            $category,
            json_encode($data, JSON_UNESCAPED_UNICODE)
        ]);

        $files = new StudentFiles($pdo);
        $uploaded = 0;

        foreach ($_FILES['docs']['name'] ?? [] as $i => $unused) {
            if (($_FILES['docs']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $file = [];

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
            foreach (['name', 'tmp_name', 'size', 'error', 'type'] as $key) {
                $file[$key] = $_FILES['docs'][$key][$i];
            }

<<<<<<< HEAD
            $uploads[$type] = $file;
        }

        $pdo->beginTransaction();
        $pdo->prepare(
            'INSERT INTO student_registration_applications (student_lrn, enrollment_category, application_data)
             VALUES (?, ?, ?)'
        )->execute([$lrn, $category, json_encode($data, JSON_UNESCAPED_UNICODE)]);

        foreach ($uploads as $type => $file) {
            $files->save_file($lrn, $type, $file);
        }
        $pdo->commit();

        $message = 'Registration submitted with ' . count($uploads) . ' document(s). '
            . 'The Registrar will review it. You may also bring the physical copies to school.';
        if ($data['guidance_interview_required']) {
            $message .= ' New students and transferees also need a guidance interview; the school will tell you when to visit the Guidance Office.';
        }

        flashRedirect('parent_register.php?submitted=1', 'success', $message);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Registration: ' . $e->getMessage());
=======
            $files->save_file($lrn, $files->types()[$i], $file);
            $uploaded++;
        }

        $success = 'Registration submitted. ' . $uploaded . ' document(s) uploaded. The Registrar will review your requirements. You may also submit physical copies at school.';

    } catch (Throwable $e) {
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        $error = $e instanceof PDOException
            ? 'Unable to submit. Please check the information or contact the school.'
            : $e->getMessage();
    }
}
<<<<<<< HEAD
?>
=======

$phoneFields = [
    'student_contact_number',
    'father_contact_number',
    'mother_contact_number',
    'guardian_contact_number',
    'parent_contact',
    'emergency_contact_number',
];
?>

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
<<<<<<< HEAD
    <title>Student Registration | ELTNHS</title>
    <link href="../assets/bootstrap.min.css" rel="stylesheet">
=======

    <title>Student Registration | ELTNHS</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>

<div class="container py-4" style="max-width: 1050px;">
    <div class="card p-4">

        <h2 class="page-title">ELTNHS Student Registration</h2>

        <p class="text-muted">
<<<<<<< HEAD
            Parent/guardian online registration form for <strong>new students and transferees</strong>,
            and for students who are using this online system for the first time.
            Students who already have a record at ELTNHS do not need to register again.
        </p>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($submitted): ?>
            <?php renderFlash(); ?>
            <div class="d-flex gap-2 flex-wrap">
                <a class="btn btn-primary" href="../auth/login.php">Back to Login</a>
                <a class="btn btn-outline-primary" href="parent_register.php">Register Another Learner</a>
            </div>
        <?php else: ?>

            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
=======
            Parent/guardian online registration form. Upload JPG, PNG or PDF documents
            (up to 5 MB each), or submit physical copies at school.
        </p>

        <?php if ($error): ?>
            <div class="alert alert-danger" role="alert">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <?= e($success) ?>
            </div>
        <?php else: ?>

            <form method="post" enctype="multipart/form-data" novalidate>

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrfToken()) ?>"
                >
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

                <h5 class="mt-2">Enrollment Information</h5>

                <div class="row g-3">
                    <div class="col-md-4">
<<<<<<< HEAD
                        <label class="form-label" for="student_lrn">12-digit LRN *</label>
                        <input class="form-control" id="student_lrn" name="student_lrn"
                               maxlength="12" pattern="[0-9]{12}" inputmode="numeric"
                               value="<?= e(formValue('student_lrn')) ?>" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label" for="enrollment_category">Enrollment Category *</label>
                        <select class="form-select" id="enrollment_category" name="enrollment_category" required>
                            <option value="">Select</option>
                            <?php foreach ($categories as $value => $label): ?>
                                <option value="<?= e($value) ?>" <?= formValue('enrollment_category') === $value ? 'selected' : '' ?>>
                                    <?= e($label) ?>
                                </option>
=======
                        <label class="form-label">12-digit LRN *</label>
                        <input
                            class="form-control"
                            name="student_lrn"
                            value="<?= e($_POST['student_lrn'] ?? '') ?>"
                            maxlength="12"
                            pattern="[0-9]{12}"
                            title="LRN must contain exactly 12 digits"
                            required
                        >
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Enrollment Category *</label>
                        <select class="form-select" name="enrollment_category" required>
                            <option value="">Select</option>
                            <?php foreach (['Incoming', 'Returning', 'Transferee', 'Balik-Aral'] as $cat): ?>
                                <option <?= (($_POST['enrollment_category'] ?? '') === $cat) ? 'selected' : '' ?>><?= e($cat) ?></option>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
<<<<<<< HEAD
                        <label class="form-label" for="psa_birth_certificate_no">PSA Birth Certificate No.</label>
                        <input class="form-control" id="psa_birth_certificate_no" name="psa_birth_certificate_no"
                               value="<?= e(formValue('psa_birth_certificate_no')) ?>">
                    </div>
                </div>

                <p class="small text-muted mt-2 mb-0">
                    New students and transferees are required to have a guidance interview before enrollment is approved.
                </p>

=======
                        <label class="form-label">PSA Birth Certificate No.</label>
                        <input class="form-control" name="psa_birth_certificate_no" value="<?= e($_POST['psa_birth_certificate_no'] ?? '') ?>">
                    </div>
                </div>

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                <h5 class="mt-4">Student Information</h5>

                <div class="row g-3">
                    <?php
                    $inputs = [
<<<<<<< HEAD
                        'first_name'             => 'First Name *',
                        'middle_name'            => 'Middle Name',
                        'last_name'              => 'Last Name *',
                        'extension_name'         => 'Suffix',
                        'birth_date'             => 'Birth Date *',
                        'place_of_birth'         => 'Place of Birth',
                        'religion'               => 'Religion',
                        'mother_tongue'          => 'Mother Tongue',
                        'student_email'          => 'Student Email',
                        'student_contact_number' => 'Student Contact Number',
                    ];
                    ?>
                    <?php foreach ($inputs as $name => $label): ?>
                        <div class="col-md-4">
                            <label class="form-label" for="<?= $name ?>"><?= e($label) ?></label>
                            <input class="form-control" id="<?= $name ?>" name="<?= $name ?>"
                                   value="<?= e(formValue($name)) ?>"
                                   <?= $name === 'birth_date' ? 'type="date"' : '' ?>
                                   <?= $name === 'student_email' ? 'type="email"' : '' ?>
                                   <?= in_array($name, ['first_name', 'last_name', 'birth_date'], true) ? 'required' : '' ?>>
=======
                        'first_name' => 'First Name *',
                        'middle_name' => 'Middle Name',
                        'last_name' => 'Last Name *',
                        'extension_name' => 'Suffix',
                        'birth_date' => 'Birth Date *',
                        'place_of_birth' => 'Place of Birth',
                        'religion' => 'Religion',
                        'mother_tongue' => 'Mother Tongue',
                        'student_email' => 'Student Email',
                        'student_contact_number' => 'Student Contact Number'
                    ];

                    foreach ($inputs as $name => $label):
                        $isPhone = in_array($name, $phoneFields, true);
                        $isEmail = ($name === 'student_email');
                    ?>
                        <div class="col-md-4">
                            <label class="form-label">
                                <?= e($label) ?>
                            </label>

                            <input
                                class="form-control"
                                name="<?= $name ?>"
                                value="<?= e($_POST[$name] ?? '') ?>"
                                <?= $name === 'birth_date' ? 'type="date"' : '' ?>
                                <?= $isEmail ? 'type="email"' : '' ?>
                                <?= $isPhone ? 'type="tel" maxlength="11" pattern="[0-9]{11}" title="Must be an 11-digit number"' : '' ?>
                                <?= $name === 'birth_date' || in_array($name, ['first_name', 'last_name']) ? 'required' : '' ?>
                            >
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                        </div>
                    <?php endforeach; ?>

                    <div class="col-md-4">
<<<<<<< HEAD
                        <label class="form-label" for="sex">Sex *</label>
                        <select class="form-select" id="sex" name="sex" required>
                            <option value="">Select</option>
                            <?php foreach (['Male', 'Female'] as $sex): ?>
                                <option <?= formValue('sex') === $sex ? 'selected' : '' ?>><?= $sex ?></option>
=======
                        <label class="form-label">Sex *</label>
                        <select class="form-select" name="sex" required>
                            <option value="">Select</option>
                            <?php foreach (['Male', 'Female'] as $sexOpt): ?>
                                <option <?= (($_POST['sex'] ?? '') === $sexOpt) ? 'selected' : '' ?>><?= e($sexOpt) ?></option>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
<<<<<<< HEAD
                        <label class="form-label" for="is_ip_member">IP Member</label>
                        <select class="form-select" id="is_ip_member" name="is_ip_member">
                            <option value="">No</option>
                            <option value="1" <?= formValue('is_ip_member') === '1' ? 'selected' : '' ?>>Yes</option>
=======
                        <label class="form-label">IP Member</label>
                        <select class="form-select" name="is_ip_member">
                            <option value="" <?= (($_POST['is_ip_member'] ?? '') === '') ? 'selected' : '' ?>>No</option>
                            <option value="1" <?= (($_POST['is_ip_member'] ?? '') === '1') ? 'selected' : '' ?>>Yes</option>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                        </select>
                    </div>

                    <div class="col-md-4">
<<<<<<< HEAD
                        <label class="form-label" for="is_4ps_beneficiary">4Ps Beneficiary</label>
                        <select class="form-select" id="is_4ps_beneficiary" name="is_4ps_beneficiary">
                            <option value="">No</option>
                            <option value="1" <?= formValue('is_4ps_beneficiary') === '1' ? 'selected' : '' ?>>Yes</option>
=======
                        <label class="form-label">4Ps Beneficiary</label>
                        <select class="form-select" name="is_4ps_beneficiary">
                            <option value="" <?= (($_POST['is_4ps_beneficiary'] ?? '') === '') ? 'selected' : '' ?>>No</option>
                            <option value="1" <?= (($_POST['is_4ps_beneficiary'] ?? '') === '1') ? 'selected' : '' ?>>Yes</option>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                        </select>
                    </div>
                </div>

<<<<<<< HEAD
                <?php renderStudentAddresses($_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : []); ?>

                <h5 class="mt-4">Parents and Guardian</h5>
                <p class="small text-muted">Enter the parents' names as they appear on the birth certificate. Fill in at least the person you choose as the primary contact.</p>

                <?php
                $personLabels = [
                    'Father'   => ['First Name', 'Middle Name', 'Last Name', 'Contact Number'],
                    'Mother'   => ['First Name', 'Middle Name', 'Maiden Last Name', 'Contact Number'],
                    'Guardian' => ['First Name', 'Middle Name', 'Last Name', 'Contact Number'],
                ];
                ?>

                <?php foreach (['Father', 'Mother'] as $role): ?>
                    <h6 class="mt-3"><?= $role === 'Mother' ? "Mother's Maiden Name" : "Father's Name" ?></h6>
                    <div class="row g-3">
                        <?php foreach ($familyPeople[$role] as $i => $field): ?>
                            <div class="col-md-3">
                                <label class="form-label" for="<?= $field ?>"><?= e($personLabels[$role][$i]) ?></label>
                                <input class="form-control" id="<?= $field ?>" name="<?= $field ?>" maxlength="<?= $i === 3 ? 20 : 60 ?>"
                                       <?= $i === 3 ? 'type="tel" inputmode="tel" placeholder="09XXXXXXXXX"' : '' ?>
                                       value="<?= e(formValue($field)) ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>

                <div class="form-check mt-3">
                    <input type="hidden" name="has_guardian" value="0">
                    <input class="form-check-input" type="checkbox" id="has_guardian" name="has_guardian" value="1" <?= isChecked('has_guardian') ? 'checked' : '' ?>>
                    <label class="form-check-label" for="has_guardian">The learner lives with a guardian who is not a parent</label>
                </div>

                <div class="row g-3 mt-0" data-show-when="has_guardian">
                    <?php foreach ($familyPeople['Guardian'] as $i => $field): ?>
                        <div class="col-md-3">
                            <label class="form-label" for="<?= $field ?>">Guardian <?= e($personLabels['Guardian'][$i]) ?></label>
                            <input class="form-control" id="<?= $field ?>" name="<?= $field ?>" maxlength="<?= $i === 3 ? 20 : 60 ?>"
                                   <?= $i === 3 ? 'type="tel" inputmode="tel" placeholder="09XXXXXXXXX"' : '' ?>
                                   value="<?= e(formValue($field)) ?>">
                        </div>
                    <?php endforeach; ?>
                    <div class="col-md-3">
                        <label class="form-label" for="guardian_relationship">Relationship to Learner</label>
                        <input class="form-control" id="guardian_relationship" name="guardian_relationship" maxlength="60"
                               placeholder="e.g. Grandmother, Aunt" value="<?= e(formValue('guardian_relationship')) ?>">
                    </div>
                </div>

                <div class="row g-3 mt-1">
                    <div class="col-md-4">
                        <label class="form-label" for="primary_contact">Primary Contact Person *</label>
                        <select class="form-select" id="primary_contact" name="primary_contact" required>
                            <option value="">Select</option>
                            <?php foreach ($primaryContacts as $contact): ?>
                                <option <?= formValue('primary_contact') === $contact ? 'selected' : '' ?>><?= e($contact) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="parent_email">Parent / Guardian Email</label>
                        <input class="form-control" type="email" id="parent_email" name="parent_email" maxlength="120" value="<?= e(formValue('parent_email')) ?>">
                    </div>
=======
                <h5 class="mt-4">Current Address</h5>

                <div class="row g-3">
                    <?php
                    foreach ([
                        'current_house_no' => 'House / Building No.',
                        'current_street_sitio' => 'Street / Sitio',
                        'current_barangay' => 'Barangay',
                        'current_municipality' => 'Municipality / City',
                        'current_province' => 'Province',
                        'current_zip_code' => 'ZIP Code'
                    ] as $name => $label):
                    ?>
                        <div class="col-md-4">
                            <label class="form-label">
                                <?= e($label) ?>
                            </label>
                            <input class="form-control" name="<?= $name ?>" value="<?= e($_POST[$name] ?? '') ?>">
                        </div>
                    <?php endforeach; ?>
                </div>

                <h5 class="mt-4">Permanent Address</h5>

                <div class="row g-3">
                    <div class="col-12">
                        <label>
                            <input
                                type="hidden"
                                name="permanent_same_as_current"
                                value="0"
                            >

                            <input
                                type="checkbox"
                                name="permanent_same_as_current"
                                value="1"
                                <?= !isset($_POST['permanent_same_as_current']) || $_POST['permanent_same_as_current'] === '1' ? 'checked' : '' ?>
                            >

                            Same as current address
                        </label>
                    </div>

                    <?php
                    foreach ([
                        'permanent_house_no' => 'House / Building No.',
                        'permanent_street_sitio' => 'Street / Sitio',
                        'permanent_barangay' => 'Barangay',
                        'permanent_municipality' => 'Municipality / City',
                        'permanent_province' => 'Province',
                        'permanent_zip_code' => 'ZIP Code'
                    ] as $name => $label):
                    ?>
                        <div class="col-md-4">
                            <label class="form-label">
                                <?= e($label) ?>
                            </label>
                            <input class="form-control" name="<?= $name ?>" value="<?= e($_POST[$name] ?? '') ?>">
                        </div>
                    <?php endforeach; ?>
                </div>

                <h5 class="mt-4">Parent / Guardian Information</h5>

                <div class="row g-3">
                    <?php
                    foreach ([
                        'parent_name' => 'Parent / Guardian Full Name *',
                        'parent_relationship' => 'Relationship to Student *',
                        'parent_contact' => 'Contact Number *',
                        'parent_email' => 'Email',
                        'father_first_name' => 'Father First Name',
                        'father_middle_name' => 'Father Middle Name',
                        'father_last_name' => 'Father Last Name',
                        'father_contact_number' => 'Father Contact',
                        'mother_maiden_first_name' => 'Mother First Name',
                        'mother_maiden_middle_name' => 'Mother Middle Name',
                        'mother_maiden_last_name' => 'Mother Maiden Last Name',
                        'mother_contact_number' => 'Mother Contact',
                        'guardian_first_name' => 'Guardian First Name',
                        'guardian_middle_name' => 'Guardian Middle Name',
                        'guardian_last_name' => 'Guardian Last Name',
                        'guardian_contact_number' => 'Guardian Contact',
                        'guardian_relationship' => 'Guardian Relationship'
                    ] as $name => $label):
                        $isPhone = in_array($name, $phoneFields, true);
                    ?>
                        <div class="col-md-4">
                            <label class="form-label">
                                <?= e($label) ?>
                            </label>

                            <input
                                class="form-control"
                                name="<?= $name ?>"
                                value="<?= e($_POST[$name] ?? '') ?>"
                                <?= $name === 'parent_email' ? 'type="email"' : '' ?>
                                <?= $isPhone ? 'type="tel" maxlength="11" pattern="[0-9]{11}" title="Must be an 11-digit number"' : '' ?>
                                <?= in_array($name, ['parent_name', 'parent_relationship', 'parent_contact']) ? 'required' : '' ?>
                            >
                        </div>
                    <?php endforeach; ?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                </div>

                <h5 class="mt-4">Health and Emergency Information</h5>

                <div class="row g-3">
                    <?php
<<<<<<< HEAD
                    $healthInputs = [
                        'medical_conditions'       => 'Medical Conditions',
                        'current_medications'      => 'Current Medications',
                        'special_medical_concerns' => 'Special Medical Concerns',
                    ];
                    ?>
                    <?php foreach ($healthInputs as $name => $label): ?>
                        <div class="col-md-4">
                            <label class="form-label" for="<?= $name ?>"><?= e($label) ?></label>
                            <input class="form-control" id="<?= $name ?>" name="<?= $name ?>" maxlength="150" value="<?= e(formValue($name)) ?>">
=======
                    foreach ([
                        'medical_conditions' => 'Medical Conditions',
                        'current_medications' => 'Current Medications',
                        'special_medical_concerns' => 'Special Medical Concerns',
                        'emergency_contact_name' => 'Emergency Contact Name',
                        'emergency_contact_relationship' => 'Emergency Contact Relationship',
                        'emergency_contact_number' => 'Emergency Contact Number'
                    ] as $name => $label):
                        $isPhone = in_array($name, $phoneFields, true);
                    ?>
                        <div class="col-md-4">
                            <label class="form-label">
                                <?= e($label) ?>
                            </label>
                            <input
                                class="form-control"
                                name="<?= $name ?>"
                                value="<?= e($_POST[$name] ?? '') ?>"
                                <?= $isPhone ? 'type="tel" maxlength="11" pattern="[0-9]{11}" title="Must be an 11-digit number"' : '' ?>
                            >
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                        </div>
                    <?php endforeach; ?>
                </div>

<<<<<<< HEAD
                <div class="form-check mt-3">
                    <input type="hidden" name="emergency_same_as_primary" value="0">
                    <input class="form-check-input" type="checkbox" id="emergency_same_as_primary" name="emergency_same_as_primary" value="1"
                           data-same-as="emergency-contact" <?= isChecked('emergency_same_as_primary', true) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="emergency_same_as_primary">Emergency contact is the same as the primary contact</label>
                </div>

                <div class="row g-3 mt-0" id="emergency-contact">
                    <div class="col-md-4">
                        <label class="form-label" for="emergency_contact_name">Emergency Contact Name *</label>
                        <input class="form-control" id="emergency_contact_name" name="emergency_contact_name" maxlength="120" value="<?= e(formValue('emergency_contact_name')) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="emergency_contact_relationship">Relationship</label>
                        <input class="form-control" id="emergency_contact_relationship" name="emergency_contact_relationship" maxlength="60" value="<?= e(formValue('emergency_contact_relationship')) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="emergency_contact_number">Contact Number *</label>
                        <input class="form-control" type="tel" inputmode="tel" id="emergency_contact_number" name="emergency_contact_number" maxlength="20" value="<?= e(formValue('emergency_contact_number')) ?>" required>
                    </div>
                </div>

=======
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                <h5 class="mt-4">Previous School Information</h5>

                <div class="row g-3">
                    <?php
<<<<<<< HEAD
                    $schoolInputs = [
                        'previous_school'           => 'Previous School',
                        'last_grade_completed'      => 'Last Grade Completed',
                        'last_school_year_attended' => 'Last School Year Attended',
                    ];
                    ?>
                    <?php foreach ($schoolInputs as $name => $label): ?>
                        <div class="col-md-4">
                            <label class="form-label" for="<?= $name ?>"><?= e($label) ?></label>
                            <input class="form-control" id="<?= $name ?>" name="<?= $name ?>"
                                   value="<?= e(formValue($name)) ?>">
=======
                    foreach ([
                        'previous_school' => 'Previous School',
                        'last_grade_completed' => 'Last Grade Completed',
                        'last_school_year_attended' => 'Last School Year Attended'
                    ] as $name => $label):
                    ?>
                        <div class="col-md-4">
                            <label class="form-label">
                                <?= e($label) ?>
                            </label>
                            <input class="form-control" name="<?= $name ?>" value="<?= e($_POST[$name] ?? '') ?>">
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="card p-3 mt-4">
                    <h5>Preferred Distance Learning Modalities</h5>
<<<<<<< HEAD
=======

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                    <p>
                        If the school implements distance learning aside from face-to-face
                        instruction, what would you prefer for your child? Check all that apply.
                    </p>

<<<<<<< HEAD
                    <?php
                    $modalities = [
                        'Blended / Combination',
                        'Educational Television',
                        'Homeschooling',
                        'Modular - Digital',
                        'Modular - Print',
                        'Online',
                        'Radio-Based',
                    ];
                    $chosenModalities = (array)($_POST['distance_learning'] ?? []);
                    ?>
                    <div class="row">
                        <?php foreach ($modalities as $modality): ?>
                            <div class="col-md-6 mb-2">
                                <label>
                                    <input type="checkbox" name="distance_learning[]" value="<?= e($modality) ?>"
                                           <?= in_array($modality, $chosenModalities, true) ? 'checked' : '' ?>>
=======
                    <div class="row">
                        <?php
                        $selectedModalities = $_POST['distance_learning'] ?? [];
                        foreach ([
                            'Blended / Combination',
                            'Educational Television',
                            'Homeschooling',
                            'Modular - Digital',
                            'Modular - Print',
                            'Online',
                            'Radio-Based'
                        ] as $modality):
                        ?>
                            <div class="col-md-6 mb-2">
                                <label>
                                    <input
                                        type="checkbox"
                                        name="distance_learning[]"
                                        value="<?= e($modality) ?>"
                                        <?= in_array($modality, $selectedModalities, true) ? 'checked' : '' ?>
                                    >
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                                    <?= e($modality) ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="card p-3 mt-4">
<<<<<<< HEAD
                    <h5>Enrollment Documents</h5>
                    <p class="text-muted small mb-3">
                        Documents marked * are required: the SF 9 (Report Card) and the Birth Certificate.
                        Other documents, such as the SF 10, may be submitted later.
                        JPG, PNG or PDF only, up to 5 MB each. Make sure photos are clear and readable;
                        you can re-upload a document later from the student portal if the Registrar asks for a clearer copy.
                        <?php if ($error): ?>
                            <br><strong>Please choose your files again.</strong>
                        <?php endif; ?>
                    </p>

                    <div class="row g-3">
                        <?php foreach ($documentTypes as $i => $doc): ?>
                            <?php $isRequired = isRequiredDocument($doc); ?>
                            <div class="col-md-6">
                                <label class="form-label" for="doc_<?= (int)$i ?>">
                                    <?= e($doc) ?><?= $isRequired ? ' *' : '' ?>
                                </label>
                                <input class="form-control" id="doc_<?= (int)$i ?>" type="file" name="docs[]"
                                       accept=".jpg,.jpeg,.png,.pdf" <?= $isRequired ? 'required' : '' ?>>
=======
                    <h5>Enrollment Documents (optional uploads)</h5>

                    <p class="text-muted small">
                        JPG, PNG, PDF only. Maximum 5 MB per file.
                        You may submit physical documents to the Registrar instead.
                    </p>

                    <div class="row g-3">
                        <?php foreach ((new StudentFiles($pdo))->types() as $i => $doc): ?>
                            <div class="col-md-6">
                                <label class="form-label">
                                    <?= e($doc) ?>
                                </label>

                                <input
                                    class="form-control"
                                    type="file"
                                    name="docs[]"
                                    accept=".jpg,.jpeg,.png,.pdf"
                                >
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

<<<<<<< HEAD
                <div class="card p-3 mt-4">
                    <h5>Data Privacy Consent *</h5>

                    <div class="border rounded p-3 mb-3 small" style="max-height: 260px; overflow-y: auto; background: #f8fafc;">
                        <p>
                            In compliance with the Data Privacy Act of 2012 (Republic Act No. 10173) and its
                            Implementing Rules and Regulations, Eastern La Trinidad National High School (ELTNHS)
                            asks for your consent before collecting and processing the personal information in this form.
                        </p>
                        <p class="mb-1"><strong>What we collect.</strong></p>
                        <p>
                            The learner's personal details, address, family and guardian contacts, health and emergency
                            information, previous school records, 4Ps and IP membership, and the documents you upload.
                        </p>
                        <p class="mb-1"><strong>Why we collect it.</strong></p>
                        <p>
                            To process registration and enrollment, create or update the learner's profile in the
                            DepEd Learner Information System, keep school records, contact the family, give guidance
                            and health services, and prepare reports required by DepEd.
                        </p>
                        <p class="mb-1"><strong>Who can see it.</strong></p>
                        <p>
                            Only authorized school personnel, such as the Registrar, advisers, guidance counselors and
                            clinic personnel, as their work requires, and DepEd or other government offices when the law requires it.
                            The school will not sell or share this information for any other purpose.
                        </p>
                        <p class="mb-1"><strong>How we protect and keep it.</strong></p>
                        <p>
                            Records are stored in the school's information system with access controls and are kept only
                            as long as DepEd record-keeping rules require.
                        </p>
                        <p class="mb-1"><strong>Your rights.</strong></p>
                        <p class="mb-0">
                            You may ask to see, correct, or update the learner's information, and ask questions or raise
                            concerns about how it is handled, by contacting the School Registrar.
                        </p>
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="privacy_consent" value="1"
                               id="privacy_consent" <?= !empty($_POST['privacy_consent']) ? 'checked' : '' ?> required>
                        <label class="form-check-label" for="privacy_consent">
                            I have read and understood the Data Privacy Consent above, and I agree to the collection
                            and processing of the learner's personal information for these purposes.
                        </label>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="privacy_consent_signed_by">
                                Signature (type your full name) *
                            </label>
                            <input class="form-control" id="privacy_consent_signed_by" name="privacy_consent_signed_by"
                                   value="<?= e(formValue('privacy_consent_signed_by')) ?>" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="privacy_consent_signer_role">Signing as *</label>
                            <select class="form-select" id="privacy_consent_signer_role" name="privacy_consent_signer_role" required>
                                <option value="">Select</option>
                                <?php foreach ($signerRoles as $signerRole): ?>
                                    <option <?= formValue('privacy_consent_signer_role') === $signerRole ? 'selected' : '' ?>>
                                        <?= e($signerRole) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" name="certify" value="1" id="certify"
                           <?= !empty($_POST['certify']) ? 'checked' : '' ?> required>
=======
                <div class="form-check mt-3">
                    <input
                        class="form-check-input"
                        type="checkbox"
                        name="certify"
                        value="1"
                        id="certify"
                        <?= !empty($_POST['certify']) ? 'checked' : '' ?>
                        required
                    >

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                    <label class="form-check-label" for="certify">
                        I hereby certify that the information given is true and correct
                        to the best of my knowledge, and I allow DepEd to use my child's
                        details to create or update their learner profile in the Learner
                        Information System.
                    </label>
                </div>

                <div class="alert alert-info mt-4 mb-3">
                    Submitting this form does not mean the student is officially enrolled.
                    The Registrar must verify the information and documents first.
                </div>

<<<<<<< HEAD
                <button class="btn btn-primary" type="submit">Submit Registration</button>
=======
                <button class="btn btn-primary">
                    Submit Registration
                </button>

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
            </form>

        <?php endif; ?>

    </div>
</div>

<<<<<<< HEAD
<script src="../assets/ph-address.js"></script>
</body>
</html>
=======
</body>
</html>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
