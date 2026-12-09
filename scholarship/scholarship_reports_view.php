<?php
$programList = $pdo->query('SELECT program_id, program_name, program_status, available_slots FROM scholarship_programs ORDER BY program_name')->fetchAll(PDO::FETCH_ASSOC);
$fProgram = (int)($_GET['program_id'] ?? 0);
$programFilter = $fProgram ? ' AND p.program_id = ' . $fProgram : '';
$programLabel = 'All scholarships';
foreach ($programList as $pl) {
    if ((int)$pl['program_id'] === $fProgram) {
        $programLabel = $pl['program_name'];
    }
}

$byProgram = $pdo->query(
    "SELECT p.program_name, p.program_status, p.available_slots,
            SUM(a.application_status <> 'Withdrawn') AS applicants,
            SUM(a.application_status IN ('Pending', 'For Verification')) AS pending,
            SUM(a.application_status IN ('Verified', 'Submitted to Provider')) AS verified,
            SUM(a.application_status = 'Approved') AS approved,
            SUM(a.application_status = 'Rejected') AS rejected,
            SUM(a.application_status = 'Withdrawn') AS withdrawn
     FROM scholarship_programs p
     LEFT JOIN scholarship_applications a ON a.program_id = p.program_id
     WHERE 1 = 1 $programFilter
     GROUP BY p.program_id
     ORDER BY p.program_name"
)->fetchAll(PDO::FETCH_ASSOC);

$beneficiaries = $pdo->query(
    "SELECT s.student_lrn, CONCAT(s.last_name, ', ', s.first_name) AS learner, s.sex, p.program_name,
            aw.award_status, aw.award_start_date, aw.renewal_eligibility, aw.renewal_note, aw.renewal_checked_at,
            (SELECT CONCAT(e.grade_level, ' · ', COALESCE(cs.section_name, 'No section'))
             FROM enrollments e JOIN school_years sy ON sy.school_year_id = e.school_year_id
             LEFT JOIN class_sections cs ON cs.section_id = e.section_id
             WHERE e.student_lrn = s.student_lrn ORDER BY sy.school_year_name DESC, e.enrollment_id DESC LIMIT 1) AS placement,
            (SELECT COUNT(*) FROM assistance_distributions d WHERE d.award_id = aw.award_id) AS distributions
     FROM scholarship_awards aw
     JOIN scholarship_applications a ON a.application_id = aw.application_id
     JOIN scholarship_programs p ON p.program_id = a.program_id
     JOIN students s ON s.student_lrn = a.student_lrn
     WHERE 1 = 1 $programFilter
     ORDER BY p.program_name, s.last_name, s.first_name"
)->fetchAll(PDO::FETCH_ASSOC);

$activeBeneficiaries = array_values(array_filter($beneficiaries, static fn($b) => in_array($b['award_status'], ['Active', 'For Renewal', 'Renewed'], true)));
$renewalCounts = array_merge(array_fill_keys(RENEWAL_STATUSES, 0), array_count_values(array_column($beneficiaries, 'renewal_eligibility')));

$fourPs = $pdo->query(
    "SELECT e.grade_level, SUM(s.sex = 'Male') AS male, SUM(s.sex = 'Female') AS female, COUNT(*) AS total
     FROM enrollments e
     JOIN students s ON s.student_lrn = e.student_lrn
     JOIN school_years sy ON sy.school_year_id = e.school_year_id AND sy.year_status = 'Current'
     WHERE s.is_4ps_beneficiary = 1 AND e.enrollment_status IN ('Temporarily Enrolled', 'Officially Enrolled')
     GROUP BY e.grade_level ORDER BY e.grade_level + 0"
)->fetchAll(PDO::FETCH_ASSOC);

$summary = [
    'Published programs'   => count(array_filter($programList, static fn($p) => $p['program_status'] === 'Published')),
    'Applications'         => array_sum(array_column($byProgram, 'applicants')),
    'Active scholars'      => count($activeBeneficiaries),
    'Eligible for renewal' => $renewalCounts['Eligible'],
];

if (($_GET['download'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="scholarship-report-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Scholarship Report', $programLabel, 'Generated ' . date('F j, Y g:i A')]);
    fputcsv($out, []);
    foreach ($summary as $label => $value) {
        fputcsv($out, [$label, $value]);
    }
    fputcsv($out, []);
    fputcsv($out, ['Applications by Scholarship']);
    fputcsv($out, ['Scholarship', 'Status', 'Applicants', 'Pending', 'Verified', 'Approved', 'Rejected', 'Withdrawn', 'Slots']);
    foreach ($byProgram as $r) {
        fputcsv($out, [$r['program_name'], $r['program_status'], (int)$r['applicants'], (int)$r['pending'], (int)$r['verified'], (int)$r['approved'], (int)$r['rejected'], (int)$r['withdrawn'], $r['available_slots'] ?? 'No limit']);
    }
    fputcsv($out, []);
    fputcsv($out, ['Scholarship Beneficiaries']);
    fputcsv($out, ['LRN', 'Learner', 'Sex', 'Grade & Section', 'Scholarship', 'Status', 'Since', 'Assistance Records']);
    foreach ($beneficiaries as $b) {
        fputcsv($out, [$b['student_lrn'], $b['learner'], $b['sex'], $b['placement'] ?? '', $b['program_name'], $b['award_status'], $b['award_start_date'], (int)$b['distributions']]);
    }
    fputcsv($out, []);
    fputcsv($out, ['Scholarship Renewal Monitoring']);
    fputcsv($out, ['LRN', 'Learner', 'Scholarship', 'Renewal Eligibility', 'Basis', 'Last Checked']);
    foreach ($beneficiaries as $b) {
        fputcsv($out, [$b['student_lrn'], $b['learner'], $b['program_name'], $b['renewal_eligibility'], $b['renewal_note'] ?? '', $b['renewal_checked_at'] ?? '']);
    }
    fputcsv($out, []);
    fputcsv($out, ['4Ps Beneficiaries Enrolled This School Year']);
    fputcsv($out, ['Grade', 'Male', 'Female', 'Total']);
    foreach ($fourPs as $f) {
        fputcsv($out, [$f['grade_level'], (int)$f['male'], (int)$f['female'], (int)$f['total']]);
    }
    fclose($out);
    exit;
}

$renewalBadge = ['Eligible' => 'success', 'Not Eligible' => 'danger', 'Pending' => 'warning', 'Not Applicable' => 'secondary'];
?>

<form method="get" class="card p-3 mb-3 no-print">
    <input type="hidden" name="view" value="reports">
    <div class="row g-2 align-items-end">
        <div class="col-md-6">
            <label class="form-label" for="r-program">Scholarship</label>
            <select class="form-select" id="r-program" name="program_id" onchange="this.form.submit()">
                <option value="">All scholarships</option>
                <?php foreach ($programList as $pl): ?>
                    <option value="<?= (int)$pl['program_id'] ?>" <?= $fProgram === (int)$pl['program_id'] ? 'selected' : '' ?>><?= e($pl['program_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
</form>

<div class="card p-3 mb-3">
    <div class="text-center mb-3">
        <strong>Eastern La Trinidad National High School</strong><br>
        Scholarship Report · <?= e($programLabel) ?><br>
        <small>Generated <?= e(date('F j, Y g:i A')) ?></small>
    </div>

    <div class="row g-3 mb-3">
        <?php foreach ($summary as $label => $value): ?>
            <div class="col-6 col-md-3">
                <div class="card stat-card h-100">
                    <div class="stat-label"><?= e($label) ?></div>
                    <div class="stat-value"><?= (int)$value ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <h5 class="mb-2">Applications by Scholarship</h5>
    <div class="table-responsive mb-4">
        <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light">
                <tr><th>Scholarship</th><th class="text-center">Applicants</th><th class="text-center">Pending</th><th class="text-center">Verified</th><th class="text-center">Approved</th><th class="text-center">Rejected</th><th class="text-center">Withdrawn</th><th class="text-center">Slots</th></tr>
            </thead>
            <tbody>
                <?php foreach ($byProgram as $r): ?>
                    <tr>
                        <td><?= e($r['program_name']) ?> <span class="small text-muted">(<?= e($r['program_status']) ?>)</span></td>
                        <?php foreach (['applicants', 'pending', 'verified', 'approved', 'rejected', 'withdrawn'] as $k): ?><td class="text-center"><?= (int)$r[$k] ?></td><?php endforeach; ?>
                        <td class="text-center"><?= $r['available_slots'] === null ? 'No limit' : (int)$r['available_slots'] ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$byProgram): ?><tr><td colspan="8" class="text-muted text-center">No scholarship programs yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>

    <h5 class="mb-2">Scholarship Beneficiaries</h5>
    <div class="table-responsive mb-4">
        <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light">
                <tr><th>Learner</th><th>Grade &amp; Section</th><th>Scholarship</th><th>Status</th><th>Since</th><th class="text-center">Assistance Records</th></tr>
            </thead>
            <tbody>
                <?php foreach ($beneficiaries as $b): ?>
                    <tr>
                        <td><?= e($b['learner']) ?><div class="small text-muted"><?= e($b['student_lrn']) ?> · <?= e($b['sex']) ?></div></td>
                        <td><?= e($b['placement'] ?? '—') ?></td>
                        <td><?= e($b['program_name']) ?></td>
                        <td><?= e($b['award_status']) ?></td>
                        <td class="text-nowrap"><?= e($b['award_start_date'] ? date('M j, Y', strtotime($b['award_start_date'])) : '—') ?></td>
                        <td class="text-center"><?= (int)$b['distributions'] ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$beneficiaries): ?><tr><td colspan="6" class="text-muted text-center">No scholarship beneficiaries yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>

    <h5 class="mb-2">Scholarship Renewal Monitoring</h5>
    <div class="d-flex flex-wrap gap-2 mb-2">
        <?php foreach ($renewalCounts as $status => $count): ?>
            <span class="badge text-bg-<?= $renewalBadge[$status] ?? 'secondary' ?> fs-6 fw-normal"><?= e($status) ?>: <?= (int)$count ?></span>
        <?php endforeach; ?>
    </div>
    <div class="table-responsive mb-4">
        <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light"><tr><th>Learner</th><th>Scholarship</th><th>Renewal</th><th>Basis</th><th>Last Checked</th></tr></thead>
            <tbody>
                <?php foreach ($beneficiaries as $b): ?>
                    <tr>
                        <td><?= e($b['learner']) ?></td>
                        <td><?= e($b['program_name']) ?></td>
                        <td><span class="badge text-bg-<?= $renewalBadge[$b['renewal_eligibility']] ?? 'secondary' ?>"><?= e($b['renewal_eligibility']) ?></span></td>
                        <td class="small"><?= e($b['renewal_note'] ?? 'Not checked yet') ?></td>
                        <td class="text-nowrap small"><?= e($b['renewal_checked_at'] ? date('M j, Y', strtotime($b['renewal_checked_at'])) : '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$beneficiaries): ?><tr><td colspan="5" class="text-muted text-center">No scholars to monitor yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>

    <h5 class="mb-2">4Ps Beneficiaries Enrolled This School Year</h5>
    <p class="small text-muted">From the learner records kept by the Registrar.</p>
    <div class="table-responsive">
        <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light"><tr><th>Grade</th><th class="text-center">Male</th><th class="text-center">Female</th><th class="text-center">Total</th></tr></thead>
            <tbody>
                <?php foreach ($fourPs as $f): ?>
                    <tr><td><?= e($f['grade_level']) ?></td><td class="text-center"><?= (int)$f['male'] ?></td><td class="text-center"><?= (int)$f['female'] ?></td><td class="text-center"><?= (int)$f['total'] ?></td></tr>
                <?php endforeach; ?>
                <tr class="table-light fw-bold">
                    <td>Total</td>
                    <td class="text-center"><?= array_sum(array_column($fourPs, 'male')) ?></td>
                    <td class="text-center"><?= array_sum(array_column($fourPs, 'female')) ?></td>
                    <td class="text-center"><?= array_sum(array_column($fourPs, 'total')) ?></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
