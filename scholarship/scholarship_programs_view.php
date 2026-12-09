<?php
$providers = $system->getAll('SELECT * FROM scholarship_providers ORDER BY provider_name');
$activeProviders = array_values(array_filter($providers, static fn($p) => $p['provider_status'] === 'Active'));
$programs = $system->getAll(
    "SELECT p.*, pr.provider_name, pr.provider_type,
            (SELECT COUNT(*) FROM scholarship_applications ap WHERE ap.program_id = p.program_id AND ap.application_status <> 'Withdrawn') AS applicants,
            (SELECT COUNT(*) FROM scholarship_awards aw JOIN scholarship_applications ap ON ap.application_id = aw.application_id WHERE ap.program_id = p.program_id) AS awarded
     FROM scholarship_programs p JOIN scholarship_providers pr ON pr.provider_id = p.provider_id
     ORDER BY FIELD(p.program_status, 'Published', 'Draft', 'Closed', 'Archived'), p.program_id DESC"
);
$editProvider = isset($_GET['edit_provider']) ? $system->getOne('SELECT * FROM scholarship_providers WHERE provider_id = ?', [(int)$_GET['edit_provider']]) : null;
$editProgram = isset($_GET['edit_program']) ? $system->getOne('SELECT * FROM scholarship_programs WHERE program_id = ?', [(int)$_GET['edit_program']]) : null;
$showProgramForm = $editProgram || isset($_GET['new_program']);
$showProviderForm = $editProvider || isset($_GET['new_provider']);
$ep = $editProgram ?: [];
$pv = $editProvider ?: [];
$val = static fn(array $arr, string $key, $default = '') => e((string)($arr[$key] ?? $default));
$epGrades = programEligibleGrades($ep + ['eligible_grades' => '']);
$statusBadge = ['Published' => 'success', 'Draft' => 'secondary', 'Closed' => 'dark', 'Archived' => 'light'];
?>

<div class="card p-3 mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <h5 class="mb-0">Programs</h5>
        <?php if (!$showProgramForm): ?>
            <a class="btn btn-primary btn-sm" href="scholarship.php?view=programs&amp;new_program=1#program-form">Add Scholarship Program</a>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr><th>Scholarship</th><th>Who Can Apply</th><th>Slots</th><th>Application Period</th><th>Applicants</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
                <?php foreach ($programs as $p): ?>
                    <?php $left = $p['available_slots'] === null ? null : max(0, (int)$p['available_slots'] - (int)$p['awarded']); ?>
                    <tr>
                        <td>
                            <strong><?= e($p['program_name']) ?></strong>
                            <div class="small text-muted"><?= e($p['provider_name']) ?><?= $p['provider_type'] ? ' · ' . e($p['provider_type']) : '' ?></div>
                            <?php if ($p['benefits']): ?><div class="small">Benefits: <?= e($p['benefits']) ?></div><?php endif; ?>
                        </td>
                        <td class="small">
                            <?php foreach (programCriteriaSummary($p) as $line): ?><div><?= e($line) ?></div><?php endforeach; ?>
                            <?php if ($p['renewal_min_average'] !== null): ?><div class="text-muted">Renewal: average of at least <?= e(number_format((float)$p['renewal_min_average'], 2)) ?></div><?php endif; ?>
                        </td>
                        <td class="small"><?= $left === null ? 'No limit' : e($left . ' left of ' . $p['available_slots']) ?></td>
                        <td class="small">
                            <?= e(($p['application_start'] ? date('M j, Y', strtotime($p['application_start'])) : 'Now') . ' – ' . ($p['application_deadline'] ? date('M j, Y', strtotime($p['application_deadline'])) : 'No deadline')) ?>
                            <div class="text-muted"><?= e($p['application_method']) ?></div>
                        </td>
                        <td class="text-center"><?= (int)$p['applicants'] ?></td>
                        <td><span class="badge text-bg-<?= $statusBadge[$p['program_status']] ?? 'secondary' ?>"><?= e($p['program_status']) ?></span></td>
                        <td class="text-end text-nowrap">
                            <a class="btn btn-sm btn-outline-primary" href="scholarship.php?view=programs&amp;edit_program=<?= (int)$p['program_id'] ?>#program-form">Edit</a>
                            <?php if (programIsOpen($p) && $p['application_method'] === 'School Managed'): ?>
                                <form method="post" class="d-inline" onsubmit="return confirm('Send a notification to every student who is eligible and has not applied yet?');">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="notify_eligible">
                                    <input type="hidden" name="program_id" value="<?= (int)$p['program_id'] ?>">
                                    <button class="btn btn-sm btn-outline-success">Notify Eligible</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$programs): ?><tr><td colspan="7" class="text-muted text-center">No scholarship programs yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($showProgramForm): ?>
<div class="card p-3 mb-3" id="program-form">
    <h5><?= $editProgram ? 'Edit Scholarship Program' : 'Add Scholarship Program' ?></h5>
    <?php if (!$activeProviders): ?>
        <p class="text-muted mb-0">Add an active scholarship provider first.</p>
    <?php else: ?>
    <form method="post" class="row g-3">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="action" value="save_program">
        <?php if ($editProgram): ?><input type="hidden" name="program_id" value="<?= (int)$ep['program_id'] ?>"><?php endif; ?>

        <div class="col-md-6"><label class="form-label" for="program_name">Scholarship Name *</label><input class="form-control" id="program_name" name="program_name" maxlength="160" value="<?= $val($ep, 'program_name') ?>" required></div>
        <div class="col-md-6"><label class="form-label" for="provider_id">Provider *</label>
            <select class="form-select" id="provider_id" name="provider_id" required>
                <?php foreach ($activeProviders as $pr): ?>
                    <option value="<?= (int)$pr['provider_id'] ?>" <?= (int)($ep['provider_id'] ?? 0) === (int)$pr['provider_id'] ? 'selected' : '' ?>><?= e($pr['provider_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12"><label class="form-label" for="description">Description</label><textarea class="form-control" id="description" name="description" rows="2"><?= $val($ep, 'description') ?></textarea></div>

        <div class="col-12"><h6 class="text-muted mb-0">Eligibility (checked automatically for each student)</h6></div>
        <div class="col-md-6">
            <span class="form-label d-block">Grade levels <span class="text-muted fw-normal">(none checked = all grades)</span></span>
            <?php foreach (SCHOLARSHIP_GRADES as $g): ?>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" id="grade-<?= e(str_replace(' ', '', $g)) ?>" name="eligible_grades[]" value="<?= e($g) ?>" <?= in_array($g, $epGrades, true) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="grade-<?= e(str_replace(' ', '', $g)) ?>"><?= e($g) ?></label>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="col-md-3"><label class="form-label" for="min_general_average">Minimum general average</label><input class="form-control" type="number" step="0.01" min="60" max="100" id="min_general_average" name="min_general_average" value="<?= $val($ep, 'min_general_average') ?>" placeholder="e.g. 85"></div>
        <div class="col-md-3"><label class="form-label" for="renewal_min_average">Average to renew</label><input class="form-control" type="number" step="0.01" min="60" max="100" id="renewal_min_average" name="renewal_min_average" value="<?= $val($ep, 'renewal_min_average') ?>" placeholder="Same as minimum"></div>
        <div class="col-12">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="requires_4ps" name="requires_4ps" value="1" <?= !empty($ep['requires_4ps']) ? 'checked' : '' ?>>
                <label class="form-check-label" for="requires_4ps">For 4Ps beneficiaries only</label>
            </div>
            <div class="form-text">Students must also be officially enrolled. Renewal also requires passing the last school year and enrolling again.</div>
        </div>
        <div class="col-md-6"><label class="form-label" for="eligibility_criteria">Other requirements (shown to students)</label><textarea class="form-control" id="eligibility_criteria" name="eligibility_criteria" rows="3"><?= $val($ep, 'eligibility_criteria') ?></textarea></div>
        <div class="col-md-6"><label class="form-label" for="required_documents">Supporting documents required (one per line)</label><textarea class="form-control" id="required_documents" name="required_documents" rows="3"><?= $val($ep, 'required_documents') ?></textarea></div>

        <div class="col-md-6"><label class="form-label" for="benefits">Scholarship benefits</label><textarea class="form-control" id="benefits" name="benefits" rows="2"><?= $val($ep, 'benefits') ?></textarea></div>
        <div class="col-md-2"><label class="form-label" for="available_slots">Slots</label><input class="form-control" type="number" min="0" max="65535" id="available_slots" name="available_slots" value="<?= $val($ep, 'available_slots') ?>" placeholder="No limit"></div>
        <div class="col-md-2"><label class="form-label" for="application_start">Applications open</label><input class="form-control" type="date" id="application_start" name="application_start" value="<?= $val($ep, 'application_start') ?>"></div>
        <div class="col-md-2"><label class="form-label" for="application_deadline">Deadline</label><input class="form-control" type="date" id="application_deadline" name="application_deadline" value="<?= $val($ep, 'application_deadline') ?>"></div>

        <div class="col-md-3"><label class="form-label" for="application_method">Application method</label>
            <select class="form-select" id="application_method" name="application_method">
                <?php foreach (['School Managed', 'External Provider'] as $m): ?>
                    <option <?= ($ep['application_method'] ?? 'School Managed') === $m ? 'selected' : '' ?>><?= e($m) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6"><label class="form-label" for="external_application_url">Provider application link (External Provider only)</label><input class="form-control" id="external_application_url" name="external_application_url" maxlength="255" placeholder="https://" value="<?= $val($ep, 'external_application_url') ?>"></div>
        <div class="col-md-3"><label class="form-label" for="program_status">Status</label>
            <select class="form-select" id="program_status" name="program_status">
                <?php foreach (['Draft', 'Published', 'Closed', 'Archived'] as $s): ?>
                    <option <?= ($ep['program_status'] ?? 'Draft') === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="post_announcement" name="post_announcement" value="1" <?= $editProgram ? '' : 'checked' ?>>
                <label class="form-check-label" for="post_announcement">Post an announcement with the application deadline for students (when Published)</label>
            </div>
            <div class="form-text">When a program is first published, every eligible student who has not applied is notified.</div>
        </div>
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary"><?= $editProgram ? 'Save Changes' : 'Add Program' ?></button>
            <a class="btn btn-outline-secondary" href="scholarship.php?view=programs">Cancel</a>
        </div>
    </form>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card p-3 mb-3" id="provider-form">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <h5 class="mb-0">Providers</h5>
        <?php if (!$showProviderForm): ?>
            <a class="btn btn-outline-primary btn-sm" href="scholarship.php?view=programs&amp;new_provider=1#provider-form">Add Provider</a>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead class="table-light"><tr><th>Provider</th><th>Type</th><th>Contact</th><th>Status</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($providers as $pr): ?>
                    <tr>
                        <td><?= e($pr['provider_name']) ?><?php if ($pr['website_url']): ?><div class="small"><a href="<?= e($pr['website_url']) ?>" target="_blank" rel="noopener noreferrer">Website</a></div><?php endif; ?></td>
                        <td><?= e($pr['provider_type'] ?? '—') ?></td>
                        <td class="small"><?= e(trim(implode(' · ', array_filter([$pr['contact_person'], $pr['contact_number'], $pr['email']]))) ?: '—') ?></td>
                        <td><span class="badge text-bg-<?= $pr['provider_status'] === 'Active' ? 'success' : 'secondary' ?>"><?= e($pr['provider_status']) ?></span></td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="scholarship.php?view=programs&amp;edit_provider=<?= (int)$pr['provider_id'] ?>#provider-form">Edit</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$providers): ?><tr><td colspan="5" class="text-muted text-center">No providers yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($showProviderForm): ?>
        <h6 class="mt-2"><?= $editProvider ? 'Edit Provider' : 'Add Provider' ?></h6>
        <form method="post" class="row g-2">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="save_provider">
            <?php if ($editProvider): ?><input type="hidden" name="provider_id" value="<?= (int)$pv['provider_id'] ?>"><?php endif; ?>
            <div class="col-md-5"><label class="form-label" for="provider_name">Provider name *</label><input class="form-control" id="provider_name" name="provider_name" maxlength="180" value="<?= $val($pv, 'provider_name') ?>" required></div>
            <div class="col-md-4"><label class="form-label" for="provider_type">Type</label><input class="form-control" id="provider_type" name="provider_type" maxlength="80" list="provider-types" placeholder="Government, Private, NGO…" value="<?= $val($pv, 'provider_type') ?>">
                <datalist id="provider-types"><option>Government</option><option>Local Government</option><option>Private</option><option>NGO</option><option>Community</option><option>School</option></datalist>
            </div>
            <div class="col-md-3"><label class="form-label" for="provider_status">Status</label>
                <select class="form-select" id="provider_status" name="provider_status">
                    <?php foreach (['Active', 'Inactive'] as $s): ?><option <?= ($pv['provider_status'] ?? 'Active') === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3"><label class="form-label" for="contact_person">Contact person</label><input class="form-control" id="contact_person" name="contact_person" maxlength="120" value="<?= $val($pv, 'contact_person') ?>"></div>
            <div class="col-md-3"><label class="form-label" for="contact_number">Contact number</label><input class="form-control" id="contact_number" name="contact_number" maxlength="30" value="<?= $val($pv, 'contact_number') ?>"></div>
            <div class="col-md-3"><label class="form-label" for="email">Email</label><input class="form-control" type="email" id="email" name="email" maxlength="120" value="<?= $val($pv, 'email') ?>"></div>
            <div class="col-md-3"><label class="form-label" for="website_url">Website</label><input class="form-control" id="website_url" name="website_url" maxlength="255" placeholder="https://" value="<?= $val($pv, 'website_url') ?>"></div>
            <div class="col-12 d-flex gap-2">
                <button class="btn btn-primary"><?= $editProvider ? 'Save Provider' : 'Add Provider' ?></button>
                <a class="btn btn-outline-secondary" href="scholarship.php?view=programs">Cancel</a>
            </div>
        </form>
    <?php endif; ?>
</div>
