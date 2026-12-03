<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/permissions.php';
require_once dirname(__DIR__, 2) . '/includes/csrf.php';

$user = require_role('faculty_staff', 'security', 'admin_dsa');
$pdo = get_db();

$students = $pdo->query(
    'SELECT s.id, s.student_id_no, s.full_name, d.code AS dept_code
     FROM students s
     JOIN departments d ON d.id = s.department_id
     WHERE s.status = "active"
     ORDER BY s.full_name ASC'
)->fetchAll();

$categories = $pdo->query(
    'SELECT id, name, category_group, severity FROM violation_categories WHERE is_active = 1 ORDER BY category_group ASC, name ASC'
)->fetchAll();
$groupedCategories = [];
foreach ($categories as $c) {
    $groupedCategories[$c['category_group'] ?: 'General Violations'][] = $c;
}

$uploadsEnabled = get_setting('evidence_uploads_enabled', '1') === '1';
$errors = [];
$form = [
    'student_id' => '',
    'category_id' => '',
    'incident_datetime' => date('Y-m-d\TH:i'),
    'location' => '',
    'description' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach (array_keys($form) as $k) {
        $form[$k] = trim((string) ($_POST[$k] ?? ''));
    }

    $studentId  = (int) $form['student_id'];
    $categoryId = (int) $form['category_id'];
    $incidentTs = strtotime($form['incident_datetime']);

    if ($studentId <= 0) {
        $errors[] = 'Please select an involved student.';
    }
    if ($categoryId <= 0) {
        $errors[] = 'Please select a violation category.';
    }
    if ($incidentTs === false || $incidentTs > time() + 300) {
        $errors[] = 'Please provide a valid incident date and time (not in the future).';
    }
    if ($form['location'] === '' || mb_strlen($form['location']) < 3) {
        $errors[] = 'Location of the incident is required.';
    }
    if ($form['description'] === '' || mb_strlen($form['description']) < 15) {
        $errors[] = 'Please enter a clear incident description (at least 15 characters).';
    }

    // Verify student and category actually exist
    if (empty($errors)) {
        $chkS = $pdo->prepare('SELECT id FROM students WHERE id = :id AND status = "active" LIMIT 1');
        $chkS->execute([':id' => $studentId]);
        if (!$chkS->fetch()) {
            $errors[] = 'Selected student is invalid or inactive.';
        }
        $chkC = $pdo->prepare('SELECT id FROM violation_categories WHERE id = :id AND is_active = 1 LIMIT 1');
        $chkC->execute([':id' => $categoryId]);
        if (!$chkC->fetch()) {
            $errors[] = 'Selected violation category is invalid.';
        }
    }

    // Optional supporting evidence validation
    $evidenceStoredName = null;
    $evidenceOrigName   = null;
    if (empty($errors) && $uploadsEnabled && !empty($_FILES['evidence']['name'])) {
        $file = $_FILES['evidence'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Evidence upload failed. Please try again.';
        } elseif ($file['size'] > 5 * 1024 * 1024) {
            $errors[] = 'Evidence file must not exceed 5 MB.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = (string) $finfo->file($file['tmp_name']);
            $allowedMimes = [
                'image/jpeg'      => 'jpg',
                'image/png'       => 'png',
                'application/pdf' => 'pdf',
            ];
            if (!isset($allowedMimes[$mime])) {
                $errors[] = 'Only JPG, PNG, or PDF evidence files are permitted.';
            } else {
                $safeName = 'ev_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $allowedMimes[$mime];
                $dest = UPLOADS_PATH . DIRECTORY_SEPARATOR . $safeName;
                if (!move_uploaded_file($file['tmp_name'], $dest)) {
                    $errors[] = 'Unable to store uploaded evidence file securely.';
                } else {
                    $evidenceStoredName = $safeName;
                    $evidenceOrigName   = substr(basename((string) $file['name']), 0, 200);
                }
            }
        }
    }

    if (empty($errors)) {
        $pdo->beginTransaction();
        try {
            $refNo = generate_report_reference($pdo);
            $stmt = $pdo->prepare(
                'INSERT INTO violation_reports
                    (reference_no, student_id, category_id, reported_by, incident_datetime, location, description, evidence_path, evidence_original_name, status)
                 VALUES
                    (:ref, :sid, :cid, :rep, :dt, :loc, :desc, :epath, :eorig, "pending_verification")'
            );
            $stmt->execute([
                ':ref'   => $refNo,
                ':sid'   => $studentId,
                ':cid'   => $categoryId,
                ':rep'   => $user['id'],
                ':dt'    => date('Y-m-d H:i:s', $incidentTs),
                ':loc'   => $form['location'],
                ':desc'  => $form['description'],
                ':epath' => $evidenceStoredName,
                ':eorig' => $evidenceOrigName,
            ]);
            $reportId = (int) $pdo->lastInsertId();
            log_audit((int) $user['id'], 'REPORT_SUBMITTED', 'violation_reports', $reportId, 'success', "Submitted report {$refNo} (Pending Verification).", $pdo);
            $pdo->commit();

            set_flash('success', "Violation report {$refNo} submitted successfully and is now pending DSA verification.");
            redirect('modules/violations/view.php?id=' . $reportId);
        } catch (Throwable $e) {
            $pdo->rollBack();
            if ($evidenceStoredName && is_file(UPLOADS_PATH . DIRECTORY_SEPARATOR . $evidenceStoredName)) {
                @unlink(UPLOADS_PATH . DIRECTORY_SEPARATOR . $evidenceStoredName);
            }
            error_log('[REPORT_SUBMIT_ERROR] ' . $e->getMessage());
            $errors[] = 'An error occurred while saving the report. Please try again.';
        }
    }
}

$pageTitle = 'Submit Violation Report';
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3">
                <h2 class="h6 mb-0 fw-bold text-navy">New Student Violation Report</h2>
            </div>
            <div class="card-body p-4">
                <div class="alert alert-light border small mb-3">
                    <i class="bi bi-info-circle text-navy me-1"></i>
                    All submitted reports are saved as <strong>Pending Verification</strong> and require official DSA review before notifying the concerned Dean.
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger small"><ul class="mb-0 ps-3"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
                <?php endif; ?>

                <form method="post" enctype="multipart/form-data" autocomplete="off">
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold" for="studentSearchInput">Involved Student</label>
                            <?php
                                $selectedStudentLabel = '';
                                $studentsJson = [];
                                foreach ($students as $s) {
                                    $label = $s['student_id_no'] . ' — ' . $s['full_name'] . ' (' . $s['dept_code'] . ')';
                                    if ((int) $form['student_id'] === (int) $s['id']) {
                                        $selectedStudentLabel = $label;
                                    }
                                    $studentsJson[] = [
                                        'id'    => (int) $s['id'],
                                        'sid'   => (string) $s['student_id_no'],
                                        'name'  => (string) $s['full_name'],
                                        'dept'  => (string) $s['dept_code'],
                                        'label' => $label,
                                    ];
                                }
                            ?>
                            <div class="position-relative" id="studentPickerWrap">
                                <input type="hidden" id="student_id" name="student_id" value="<?= (int) $form['student_id'] ?: '' ?>">
                                <div class="input-group">
                                    <span class="input-group-text bg-white text-muted"><i class="bi bi-search"></i></span>
                                    <input type="text"
                                           class="form-control"
                                           id="studentSearchInput"
                                           value="<?= e($selectedStudentLabel) ?>"
                                           placeholder="Search by Student ID, name, or dept..."
                                           autocomplete="off"
                                           required>
                                    <button type="button" class="btn btn-outline-secondary <?= $selectedStudentLabel !== '' ? '' : 'd-none' ?>" id="studentSearchClear" title="Clear selection" aria-label="Clear student">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </div>
                                <div id="studentSearchResults" class="list-group position-absolute w-100 shadow-sm mt-1 d-none" style="z-index: 1050; max-height: 240px; overflow-y: auto;"></div>
                                <div class="invalid-feedback" id="studentPickerFeedback">Please select a student from the search results.</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold" for="category_id">Violation Category</label>
                            <select class="form-select" id="category_id" name="category_id" required>
                                <option value="">-- Select Category --</option>
                                <?php foreach ($groupedCategories as $groupName => $items): ?>
                                    <optgroup label="<?= e($groupName) ?>">
                                        <?php foreach ($items as $c): ?>
                                            <option value="<?= (int) $c['id'] ?>" <?= (int) $form['category_id'] === (int) $c['id'] ? 'selected' : '' ?>>
                                                <?= e($c['name']) ?> (<?= e(ucfirst($c['severity'])) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold" for="incident_datetime">Date &amp; Time of Incident</label>
                            <input type="datetime-local" class="form-control" id="incident_datetime" name="incident_datetime" value="<?= e($form['incident_datetime']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold" for="location">Location of Incident</label>
                            <input type="text" class="form-control" id="location" name="location" value="<?= e($form['location']) ?>" required placeholder="e.g. SCS Computer Lab 1">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold" for="description">Incident Description</label>
                            <textarea class="form-control" id="description" name="description" rows="4" required placeholder="Provide factual, objective details of what occurred..."><?= e($form['description']) ?></textarea>
                        </div>
                        <?php if ($uploadsEnabled): ?>
                            <div class="col-12">
                                <label class="form-label small fw-semibold" for="evidence">Supporting Evidence (Optional — JPG, PNG, or PDF, max 5 MB)</label>
                                <input type="file" class="form-control" id="evidence" name="evidence" accept=".jpg,.jpeg,.png,.pdf">
                            </div>
                        <?php endif; ?>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Reporting Personnel</label>
                            <input type="text" class="form-control bg-light" value="<?= e($user['full_name']) ?> (<?= e($user['username']) ?>)" readonly>
                        </div>
                    </div>
                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn-navy"><i class="bi bi-send me-1"></i> Submit Report</button>
                        <a href="<?= e(url(role_dashboard_path($user['role']))) ?>" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    const students = <?= json_encode($studentsJson, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const wrap = document.getElementById('studentPickerWrap');
    const hiddenInput = document.getElementById('student_id');
    const searchInput = document.getElementById('studentSearchInput');
    const clearBtn = document.getElementById('studentSearchClear');
    const resultsEl = document.getElementById('studentSearchResults');
    if (!wrap || !hiddenInput || !searchInput || !resultsEl) return;

    let activeIdx = -1;
    let currentMatches = [];

    function renderResults(query) {
        const q = query.trim().toLowerCase();
        currentMatches = q === ''
            ? students.slice(0, 30)
            : students.filter((s) =>
                s.sid.toLowerCase().includes(q) ||
                s.name.toLowerCase().includes(q) ||
                s.dept.toLowerCase().includes(q)
            ).slice(0, 30);

        activeIdx = -1;
        resultsEl.innerHTML = '';

        if (currentMatches.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'list-group-item text-muted small py-2';
            empty.textContent = 'No matching students found.';
            resultsEl.appendChild(empty);
        } else {
            currentMatches.forEach((s, idx) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'list-group-item list-group-item-action py-2 px-3 text-start small';
                btn.dataset.idx = String(idx);
                btn.innerHTML = '<div class="fw-semibold text-navy"></div><div class="text-muted" style="font-size:0.8rem;"></div>';
                btn.firstChild.textContent = s.name;
                btn.lastChild.textContent = s.sid + ' \u00b7 ' + s.dept;
                btn.addEventListener('mousedown', function (e) {
                    e.preventDefault();
                    selectStudent(s);
                });
                resultsEl.appendChild(btn);
            });
        }
        resultsEl.classList.remove('d-none');
    }

    function selectStudent(s) {
        hiddenInput.value = String(s.id);
        searchInput.value = s.label;
        searchInput.classList.remove('is-invalid');
        if (clearBtn) clearBtn.classList.remove('d-none');
        resultsEl.classList.add('d-none');
    }

    function highlightItem(idx) {
        const items = resultsEl.querySelectorAll('button.list-group-item-action');
        items.forEach((el, i) => el.classList.toggle('active', i === idx));
        if (idx >= 0 && items[idx]) {
            items[idx].scrollIntoView({ block: 'nearest' });
        }
    }

    searchInput.addEventListener('focus', function () {
        renderResults(hiddenInput.value ? '' : searchInput.value);
    });

    searchInput.addEventListener('input', function () {
        hiddenInput.value = '';
        if (clearBtn) clearBtn.classList.toggle('d-none', searchInput.value.trim() === '');
        renderResults(searchInput.value);
    });

    searchInput.addEventListener('keydown', function (e) {
        if (resultsEl.classList.contains('d-none') || currentMatches.length === 0) return;
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            activeIdx = (activeIdx + 1) % currentMatches.length;
            highlightItem(activeIdx);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            activeIdx = (activeIdx - 1 + currentMatches.length) % currentMatches.length;
            highlightItem(activeIdx);
        } else if (e.key === 'Enter' && activeIdx >= 0) {
            e.preventDefault();
            selectStudent(currentMatches[activeIdx]);
        } else if (e.key === 'Escape') {
            resultsEl.classList.add('d-none');
        }
    });

    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            hiddenInput.value = '';
            searchInput.value = '';
            clearBtn.classList.add('d-none');
            searchInput.focus();
            renderResults('');
        });
    }

    document.addEventListener('click', function (e) {
        if (!wrap.contains(e.target)) {
            resultsEl.classList.add('d-none');
        }
    });

    const form = searchInput.closest('form');
    if (form) {
        form.addEventListener('submit', function (e) {
            if (!hiddenInput.value) {
                e.preventDefault();
                searchInput.classList.add('is-invalid');
                searchInput.focus();
                renderResults(searchInput.value);
            }
        });
    }
})();
</script>
<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
