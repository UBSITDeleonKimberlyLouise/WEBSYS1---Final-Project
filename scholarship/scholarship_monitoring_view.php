<?php
$fAward = in_array($_GET['award_status'] ?? '', AWARD_STATUSES, true) ? $_GET['award_status'] : '';
$fRenewal = in_array($_GET['renewal'] ?? '', RENEWAL_STATUSES, true) ? $_GET['renewal'] : '';
$awards = array_values(array_filter(awardRows($pdo), static fn($aw) =>
    ($fAward === '' || $aw['award_status'] === $fAward) && ($fRenewal === '' || $aw['renewal_eligibility'] === $fRenewal)));
$renewalBadge = ['Eligible' => 'success', 'Not Eligible' => 'danger', 'Pending' => 'warning', 'Not Applicable' => 'secondary'];
?>

<div class="card p-3 mb-3">
    <div class="d-flex justify-content-between align-items-end flex-wrap gap-2">
        <form method="get" class="d-flex gap-2 flex-wrap align-items-end">
            <input type="hidden" name="view" value="monitoring">
            <div>
                <label class="form-label" for="f-award">Scholarship status</label>
                <select class="form-select" id="f-award" name="award_status" onchange="this.form.submit()">
                    <option value="">All</option>
                    <?php foreach (AWARD_STATUSES as $s): ?><option <?= $fAward === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label" for="f-renewal">Renewal</label>
                <select class="form-select" id="f-renewal" name="renewal" onchange="this.form.submit()">
                    <option value="">All</option>
                    <?php foreach (RENEWAL_STATUSES as $s): ?><option <?= $fRenewal === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
                </select>
            </div>
        </form>
        <form method="post" onsubmit="return confirm('Check renewal eligibility of every scholar now? Students whose eligibility changes are notified.');">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="check_renewals">
            <button class="btn btn-primary">Check Renewal Eligibility</button>
        </form>
    </div>
    <p class="small text-muted mt-2 mb-0">
        Renewal is checked from the learner's last completed school year: they must have passed, meet the program's required average,
        and be enrolled for the current school year. You can still override the result in each record.
    </p>
</div>

<div class="card p-3">
    <h5>Scholars <span class="badge text-bg-secondary"><?= count($awards) ?></span></h5>
    <?php if (!$awards): ?><p class="text-muted mb-0">No approved scholarships yet. Approve an application to start monitoring.</p><?php endif; ?>

    <?php foreach ($awards as $aw):
        $dist = $system->getAll('SELECT * FROM assistance_distributions WHERE award_id = ? ORDER BY distribution_date DESC, distribution_id DESC', [$aw['award_id']]);
        $current = scholarshipCurrentEnrollment($pdo, $aw['student_lrn']);
        $previous = latestCompletedResult($pdo, $aw['student_lrn']);
        $currentAverage = $current ? enrollmentGeneralAverage($pdo, (int)$current['enrollment_id']) : null;
    ?>
        <details class="border rounded p-3 mb-2">
            <summary class="d-flex flex-wrap justify-content-between gap-2" style="cursor:pointer">
                <span>
                    <strong><?= e($aw['last_name'] . ', ' . $aw['first_name']) ?></strong>
                    <span class="small text-muted">LRN <?= e($aw['student_lrn']) ?> · <?= e($current['grade_level'] ?? 'Not enrolled this year') ?></span><br>
                    <span class="small text-muted"><?= e($aw['program_name']) ?></span>
                </span>
                <span>
                    <span class="badge text-bg-primary"><?= e($aw['award_status']) ?></span>
                    <span class="badge text-bg-<?= $renewalBadge[$aw['renewal_eligibility']] ?? 'secondary' ?>">Renewal: <?= e($aw['renewal_eligibility']) ?></span>
                </span>
            </summary>

            <div class="mt-3">
                <h6>Academic Performance</h6>
                <div class="row g-2 mb-2 small">
                    <div class="col-md-3"><span class="text-muted d-block">Current school year</span><?= e($current ? $current['school_year_name'] . ' · ' . $current['enrollment_status'] : 'Not enrolled') ?></div>
                    <div class="col-md-3"><span class="text-muted d-block">Current general average</span><?= $currentAverage !== null ? e(number_format($currentAverage, 2)) : 'Not complete yet' ?></div>
                    <div class="col-md-3"><span class="text-muted d-block">Last completed year</span><?= e($previous ? $previous['school_year_name'] . ' · ' . ($previous['final_result'] ?? 'No result') : 'None') ?></div>
                    <div class="col-md-3"><span class="text-muted d-block">Its general average</span><?= $previous && $previous['average'] !== null ? e(number_format($previous['average'], 2)) : 'Not available' ?></div>
                </div>
                <?php if ($aw['renewal_note']): ?>
                    <p class="small mb-2"><span class="text-muted">Renewal check<?= $aw['renewal_checked_at'] ? ' (' . e(date('M j, Y', strtotime($aw['renewal_checked_at']))) . ')' : '' ?>:</span> <?= e($aw['renewal_note']) ?></p>
                <?php endif; ?>

                <form method="post" class="row g-2 mb-3">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="action" value="update_award">
                    <input type="hidden" name="award_id" value="<?= (int)$aw['award_id'] ?>">
                    <div class="col-md-3">
                        <label class="form-label small">Scholarship status</label>
                        <select class="form-select form-select-sm" name="award_status">
                            <?php foreach (AWARD_STATUSES as $s): ?><option <?= $aw['award_status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Renewal eligibility</label>
                        <select class="form-select form-select-sm" name="renewal_eligibility">
                            <?php foreach (RENEWAL_STATUSES as $s): ?><option <?= $aw['renewal_eligibility'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Start date</label>
                        <input class="form-control form-control-sm" type="date" name="award_start_date" value="<?= e((string)$aw['award_start_date']) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">End date</label>
                        <input class="form-control form-control-sm" type="date" name="award_end_date" value="<?= e((string)$aw['award_end_date']) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label small">Academic performance record</label>
                        <textarea class="form-control form-control-sm" name="academic_performance_remarks" rows="2" maxlength="500"><?= e((string)$aw['academic_performance_remarks']) ?></textarea>
                    </div>
                    <div class="col-12"><button class="btn btn-primary btn-sm">Save Monitoring Record</button></div>
                </form>

                <h6>Assistance Distribution Records</h6>
                <?php if ($dist): ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead><tr><th>Date</th><th>Assistance</th><th>Quantity / Coverage</th><th>Remarks</th></tr></thead>
                            <tbody>
                                <?php foreach ($dist as $d): ?>
                                    <tr><td><?= e($d['distribution_date']) ?></td><td><?= e($d['assistance_description']) ?></td><td><?= e((string)$d['quantity_or_coverage']) ?></td><td><?= e((string)$d['remarks']) ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-muted small">No assistance recorded yet.</p>
                <?php endif; ?>

                <?php if (in_array($aw['award_status'], ['Active', 'For Renewal', 'Renewed'], true)): ?>
                    <form method="post" class="row g-2">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="add_distribution">
                        <input type="hidden" name="award_id" value="<?= (int)$aw['award_id'] ?>">
                        <div class="col-md-2"><label class="form-label small">Date</label><input class="form-control form-control-sm" type="date" name="distribution_date" value="<?= date('Y-m-d') ?>" required></div>
                        <div class="col-md-4"><label class="form-label small">Assistance</label><input class="form-control form-control-sm" name="assistance_description" maxlength="180" placeholder="e.g. Cash allowance, school supplies" required></div>
                        <div class="col-md-3"><label class="form-label small">Quantity / coverage</label><input class="form-control form-control-sm" name="quantity_or_coverage" maxlength="120" placeholder="e.g. ₱2,000 for Term 1"></div>
                        <div class="col-md-3"><label class="form-label small">Remarks</label><input class="form-control form-control-sm" name="remarks" maxlength="255"></div>
                        <div class="col-12"><button class="btn btn-outline-primary btn-sm">Add Distribution Record</button></div>
                    </form>
                <?php endif; ?>
            </div>
        </details>
    <?php endforeach; ?>
</div>
