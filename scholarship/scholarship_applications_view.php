<?php
$filterStatuses = ['Pending', 'For Verification', 'Verified', 'Submitted to Provider', 'Approved', 'Rejected', 'Withdrawn'];
$fStatus = in_array($_GET['status'] ?? '', $filterStatuses, true) ? $_GET['status'] : '';
$fProgram = (int)($_GET['program_id'] ?? 0);
$sql = "SELECT a.*, p.program_name, p.application_method, p.required_documents, s.last_name, s.first_name, s.is_4ps_beneficiary,
               (SELECT CONCAT(e.grade_level, ' · ', COALESCE(cs.section_name, 'No section'))
                FROM enrollments e JOIN school_years sy ON sy.school_year_id = e.school_year_id
                LEFT JOIN class_sections cs ON cs.section_id = e.section_id
                WHERE e.student_lrn = a.student_lrn ORDER BY sy.school_year_name DESC, e.enrollment_id DESC LIMIT 1) AS placement
        FROM scholarship_applications a
        JOIN scholarship_programs p ON p.program_id = a.program_id
        JOIN students s ON s.student_lrn = a.student_lrn
        WHERE 1 = 1";
$params = [];
if ($fStatus !== '') {
    $sql .= ' AND a.application_status = ?';
    $params[] = $fStatus;
}
if ($fProgram) {
    $sql .= ' AND a.program_id = ?';
    $params[] = $fProgram;
}
$apps = $system->getAll($sql . " ORDER BY FIELD(a.application_status, 'Pending', 'For Verification', 'Verified', 'Submitted to Provider', 'Approved', 'Rejected', 'Withdrawn'), a.application_id DESC LIMIT 300", $params);
$programList = $system->getAll('SELECT program_id, program_name FROM scholarship_programs ORDER BY program_name');
$badge = static fn(string $s): string => ['Approved' => 'success', 'Accepted' => 'success', 'Verified' => 'info', 'Rejected' => 'danger', 'Withdrawn' => 'dark', 'Submitted to Provider' => 'primary', 'Not Submitted' => 'secondary'][$s] ?? 'warning';
?>

<form class="card p-3 mb-3" method="get">
    <input type="hidden" name="view" value="applications">
    <div class="row g-2 align-items-end">
        <div class="col-md-5">
            <label class="form-label" for="f-program">Scholarship</label>
            <select class="form-select" id="f-program" name="program_id" onchange="this.form.submit()">
                <option value="">All scholarships</option>
                <?php foreach ($programList as $pl): ?>
                    <option value="<?= (int)$pl['program_id'] ?>" <?= $fProgram === (int)$pl['program_id'] ? 'selected' : '' ?>><?= e($pl['program_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="f-status">Status</label>
            <select class="form-select" id="f-status" name="status" onchange="this.form.submit()">
                <option value="">All statuses</option>
                <?php foreach ($filterStatuses as $st): ?><option <?= $fStatus === $st ? 'selected' : '' ?>><?= e($st) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3"><a class="btn btn-outline-secondary w-100" href="scholarship.php?view=applications">Reset</a></div>
    </div>
</form>

<div class="card p-3">
    <h5>Student Applications <span class="badge text-bg-secondary"><?= count($apps) ?></span></h5>
    <?php if (!$apps): ?><p class="text-muted mb-0">No applications found.</p><?php endif; ?>

    <?php foreach ($apps as $a):
        $docs = $system->getAll('SELECT * FROM scholarship_application_documents WHERE application_id = ? ORDER BY application_document_id', [$a['application_id']]);
        $closed = scholarshipFinalStatus($a['application_status']);
        $required = scholarshipDocNames($a['required_documents']);
        $acceptedCount = count(array_filter($docs, static fn($d) => $d['verification_status'] === 'Accepted'));
        $previous = latestCompletedResult($pdo, $a['student_lrn']);
    ?>
        <details class="border rounded p-3 mb-2" <?= isset($_GET['open']) && (int)$_GET['open'] === (int)$a['application_id'] ? 'open' : '' ?>>
            <summary class="d-flex flex-wrap justify-content-between gap-2" style="cursor:pointer">
                <span>
                    <strong><?= e($a['last_name'] . ', ' . $a['first_name']) ?></strong>
                    <span class="small text-muted">LRN <?= e($a['student_lrn']) ?> · <?= e($a['placement'] ?? 'No enrollment') ?></span><br>
                    <span class="small text-muted"><?= e($a['program_name']) ?> · Applied <?= e(date('M j, Y', strtotime($a['application_date']))) ?> · Documents accepted <?= $acceptedCount ?>/<?= count($required) ?></span>
                </span>
                <span><span class="badge text-bg-<?= $badge($a['application_status']) ?>"><?= e($a['application_status']) ?></span></span>
            </summary>

            <div class="mt-3">
                <div class="row g-2 small mb-3">
                    <div class="col-md-4"><span class="text-muted d-block">Last completed school year</span><?= e($previous ? $previous['school_year_name'] . ' · ' . ($previous['final_result'] ?? 'No result yet') : 'None on record') ?></div>
                    <div class="col-md-4"><span class="text-muted d-block">General average</span><?= $previous && $previous['average'] !== null ? e(number_format($previous['average'], 2)) : 'Not available' ?></div>
                    <div class="col-md-4"><span class="text-muted d-block">4Ps beneficiary</span><?= (int)$a['is_4ps_beneficiary'] ? 'Yes' : 'No' ?></div>
                </div>

                <h6>Supporting Documents</h6>
                <?php if (!$docs): ?><p class="text-muted">This scholarship does not require supporting documents.</p><?php endif; ?>
                <?php foreach ($docs as $d): ?>
                    <form method="post" class="row g-2 align-items-end border-bottom pb-2 mb-2">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="verify_document">
                        <input type="hidden" name="application_document_id" value="<?= (int)$d['application_document_id'] ?>">
                        <div class="col-md-3">
                            <strong><?= e($d['document_name']) ?></strong>
                            <span class="badge text-bg-<?= $badge($d['verification_status']) ?>"><?= e($d['verification_status']) ?></span><br>
                            <?php if ($d['file_path']): ?>
                                <a target="_blank" rel="noopener" href="scholarship_document.php?id=<?= (int)$d['application_document_id'] ?>">View file</a>
                            <?php else: ?>
                                <span class="text-muted small">Not submitted</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!$closed && $d['file_path']): ?>
                            <div class="col-md-3">
                                <label class="form-label small">Requirement</label>
                                <select class="form-select form-select-sm" name="requirement_name">
                                    <option value="">Keep as named</option>
                                    <?php foreach ($required as $req): ?><option <?= $req === $d['document_name'] ? 'selected' : '' ?>><?= e($req) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small">Result</label>
                                <select class="form-select form-select-sm" name="verification_status">
                                    <?php foreach (['Pending', 'Accepted', 'Rejected'] as $vs): ?><option <?= $d['verification_status'] === $vs ? 'selected' : '' ?>><?= e($vs) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Remarks (required if rejected)</label>
                                <input class="form-control form-control-sm" name="remarks" maxlength="255" value="<?= e((string)$d['remarks']) ?>">
                            </div>
                            <div class="col-md-1"><button class="btn btn-sm btn-outline-primary w-100">Save</button></div>
                        <?php elseif ($d['remarks']): ?>
                            <div class="col-md-9 small text-muted">Remarks: <?= e($d['remarks']) ?></div>
                        <?php endif; ?>
                    </form>
                <?php endforeach; ?>
                <?php if ($docs): ?>
                    <a class="btn btn-sm btn-outline-secondary mb-3" target="_blank" rel="noopener" href="scholarship_document.php?application_id=<?= (int)$a['application_id'] ?>">View all documents</a>
                <?php endif; ?>

                <h6 class="mt-2">Decision</h6>
                <?php if ($a['application_status'] === 'Approved'): ?>
                    <p class="mb-0 text-success">Approved on <?= e($a['decision_date']) ?><?= $a['decision_reference'] ? ' (Ref: ' . e($a['decision_reference']) . ')' : '' ?>. Continue under <a href="scholarship.php?view=monitoring">Scholarship Monitoring</a>.</p>
                <?php elseif ($a['application_status'] === 'Rejected'): ?>
                    <p class="mb-0 text-danger">Rejected on <?= e($a['decision_date']) ?>. Reason: <?= e($a['remarks'] ?? '—') ?></p>
                <?php elseif ($a['application_status'] === 'Withdrawn'): ?>
                    <p class="mb-0 text-muted">The student withdrew this application.</p>
                <?php else: ?>
                    <form method="post" class="row g-2">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="update_application">
                        <input type="hidden" name="application_id" value="<?= (int)$a['application_id'] ?>">
                        <div class="col-md-3">
                            <label class="form-label small">Application status</label>
                            <select class="form-select form-select-sm" name="application_status">
                                <?php foreach (APPLICATION_STATUSES as $st): ?><option <?= $a['application_status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">Decision reference</label>
                            <input class="form-control form-control-sm" name="decision_reference" maxlength="100" value="<?= e((string)$a['decision_reference']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Remarks (reason required when rejecting)</label>
                            <input class="form-control form-control-sm" name="remarks" maxlength="500" value="<?= e((string)$a['remarks']) ?>">
                        </div>
                        <div class="col-12"><button class="btn btn-primary btn-sm" onclick="return confirm('Save this decision? The student will be notified.');">Save Decision</button></div>
                    </form>
                <?php endif; ?>
            </div>
        </details>
    <?php endforeach; ?>
</div>
