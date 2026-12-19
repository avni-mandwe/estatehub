<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db_errors.php';

$user = require_role(['Agent', 'Owner', 'Admin']);
$role = (string) $user['role'];

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$pageUrl = base_url('visits/book.php');
$errors = [];
$newClient = null;
if (isset($_SESSION['_new_client_credentials'])) {
    $newClient = $_SESSION['_new_client_credentials'];
    unset($_SESSION['_new_client_credentials']);
}

// ---------------------------------------------------------------------------
// Add a new client in one transaction (same pattern as the owner form).
// ---------------------------------------------------------------------------
if (is_post() && ($_POST['action'] ?? '') === 'create_client') {
    require_csrf();

    if (!in_array($role, ['Admin', 'Agent'], true)) {
        flash('danger', 'Only an agent or admin can add a client.');
        redirect($pageUrl);
    }

    $name   = trim((string) ($_POST['name'] ?? ''));
    $email  = trim((string) ($_POST['email'] ?? ''));
    $phone  = trim((string) ($_POST['phone'] ?? ''));
    $budget = trim((string) ($_POST['preferred_budget'] ?? ''));

    if ($name === '' || mb_strlen($name) > 100) {
        $errors[] = 'Enter the client name (100 characters or fewer).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        $errors[] = 'Enter a valid e-mail address.';
    }
    if ($phone !== '' && (mb_strlen($phone) > 15 || !preg_match('/^[0-9+ -]+$/', $phone))) {
        $errors[] = 'Enter a valid phone number.';
    }
    if ($budget !== '' && (!is_numeric($budget) || (float) $budget < 0)) {
        $errors[] = 'Preferred budget must be a number of 0 or more.';
    }

    if ($errors === []) {
        $emailCheck = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $emailCheck->execute([$email]);
        if ((int) $emailCheck->fetchColumn() > 0) {
            $errors[] = 'That e-mail address is already registered.';
        }
    }

    if ($errors === []) {
        $password = bin2hex(random_bytes(5));
        try {
            $pdo->beginTransaction();
            $insUser = $pdo->prepare(
                "INSERT INTO users (name, email, password_hash, phone, role)
                 VALUES (?, ?, ?, ?, 'Client')"
            );
            $insUser->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $phone !== '' ? $phone : null]);
            $newUserId = (int) $pdo->lastInsertId();

            $insClient = $pdo->prepare('INSERT INTO clients (user_id, preferred_budget) VALUES (?, ?)');
            $insClient->execute([$newUserId, $budget !== '' ? (float) $budget : null]);
            $newClientId = (int) $pdo->lastInsertId();

            $pdo->commit();

            $_SESSION['_new_client_credentials'] = [
                'client_id' => $newClientId,
                'email' => $email,
                'password' => $password,
            ];
            flash('success', 'Client account created. Book a slot below.');
            redirect($pageUrl . '?client_id=' . $newClientId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e instanceof PDOException
                ? friendly_db_error($e)
                : 'The client account could not be created. Please try again.';
        }
    }
}

// ---------------------------------------------------------------------------
// Book a visit for the selected client.
// ---------------------------------------------------------------------------
if (is_post() && ($_POST['action'] ?? '') === 'book') {
    require_csrf();

    $clientId   = max(0, (int) ($_POST['client_id'] ?? 0));
    $propertyId = max(0, (int) ($_POST['property_id'] ?? 0));
    $datetime   = trim((string) ($_POST['visit_datetime'] ?? ''));
    $pickAgent  = max(0, (int) ($_POST['agent_id'] ?? 0));

    $when = DateTime::createFromFormat('Y-m-d\TH:i', $datetime);
    if ($when === false) {
        $errors[] = 'Choose a slot from the calendar.';
    } elseif ((int) $when->format('H') < 10 || (int) $when->format('H') > 18 || (int) $when->format('i') !== 0) {
        $errors[] = 'Choose a slot between 10:00 and 18:00.';
    } elseif ($when < new DateTime()) {
        $errors[] = 'Choose a slot in the future.';
    }

    if ($errors === []) {
        $clientCheck = $pdo->prepare('SELECT COUNT(*) FROM clients WHERE client_id = ?');
        $clientCheck->execute([$clientId]);
        if ((int) $clientCheck->fetchColumn() === 0) {
            $errors[] = 'Choose a client.';
        }
    }

    $property = false;
    if ($errors === []) {
        $propSql = "SELECT p.property_id, p.agent_id
                      FROM properties p
                     WHERE p.property_id = ? AND p.status = 'Available'";
        $propParams = [$propertyId];
        if ($role === 'Agent') {
            $propSql .= ' AND p.agent_id = ?';
            $propParams[] = (int) ($user['agent_id'] ?? 0);
        } elseif ($role === 'Owner') {
            $propSql .= ' AND p.owner_id = ?';
            $propParams[] = (int) ($user['owner_id'] ?? 0);
        }
        $propStmt = $pdo->prepare($propSql);
        $propStmt->execute($propParams);
        $property = $propStmt->fetch();
        if ($property === false) {
            $errors[] = 'Choose an Available property that belongs to you.';
        }
    }

    $agentId = null;
    if ($errors === [] && $property !== false) {
        $agentId = $property['agent_id'] !== null ? (int) $property['agent_id'] : null;
        if ($agentId === null) {
            if ($role === 'Admin' && $pickAgent > 0) {
                $agentCheck = $pdo->prepare('SELECT COUNT(*) FROM agents WHERE agent_id = ?');
                $agentCheck->execute([$pickAgent]);
                if ((int) $agentCheck->fetchColumn() > 0) {
                    $agentId = $pickAgent;
                }
            }
            if ($agentId === null) {
                $errors[] = $role === 'Admin'
                    ? 'Choose an agent for this property.'
                    : 'Ask the admin to assign an agent first.';
            }
        }
    }

    if ($errors === [] && $agentId !== null) {
        $visitAt = $when->format('Y-m-d H:i:s');

        // Pre-check mirrors the two UNIQUE keys. They stay the final guard.
        $taken = $pdo->prepare(
            'SELECT COUNT(*) FROM site_visits
              WHERE visit_datetime = ? AND (agent_id = ? OR client_id = ?)'
        );
        $taken->execute([$visitAt, $agentId, $clientId]);
        if ((int) $taken->fetchColumn() > 0) {
            $errors[] = 'This slot is already booked. Choose another slot.';
        } else {
            try {
                $insert = $pdo->prepare(
                    "INSERT INTO site_visits
                        (property_id, client_id, agent_id, visit_datetime, status, booked_by_user_id, booked_by_role)
                     VALUES (?, ?, ?, ?, 'Scheduled', ?, ?)"
                );
                $insert->execute([$propertyId, $clientId, $agentId, $visitAt, (int) $user['user_id'], $role]);

                flash('success', 'Visit booked for ' . $when->format('d M Y, g:i A') . '.');
                redirect($pageUrl . '?property_id=' . $propertyId . '&client_id=' . $clientId . '&week=' . $when->format('Y-m-d'));
            } catch (PDOException $e) {
                $driverCode = (int) ($e->errorInfo[1] ?? 0);
                $errors[] = $driverCode === 1062
                    ? 'This slot is already booked. Choose another slot.'
                    : friendly_db_error($e);
            }
        }
    }
}

// ---------------------------------------------------------------------------
// Data for the page.
// ---------------------------------------------------------------------------
$clients = $pdo->query(
    'SELECT cl.client_id, u.name, u.email, u.phone
       FROM clients cl JOIN users u ON u.user_id = cl.user_id
      ORDER BY u.name ASC'
)->fetchAll();

$propSql = "SELECT p.property_id, p.title, p.agent_id, p.owner_id,
                   l.locality_name, c.city_name, au.name AS agent_name
              FROM properties p
              JOIN localities l ON l.locality_id = p.locality_id
              JOIN pincodes pc  ON pc.pincode = l.pincode
              JOIN cities c     ON c.city_id = pc.city_id
              LEFT JOIN agents a ON a.agent_id = p.agent_id
              LEFT JOIN users au ON au.user_id = a.user_id
             WHERE p.status = 'Available'";
$propParams = [];
if ($role === 'Agent') {
    $propSql .= ' AND p.agent_id = ?';
    $propParams[] = (int) ($user['agent_id'] ?? 0);
} elseif ($role === 'Owner') {
    $propSql .= ' AND p.owner_id = ?';
    $propParams[] = (int) ($user['owner_id'] ?? 0);
}
$propSql .= ' ORDER BY p.property_id DESC';
$propStmt = $pdo->prepare($propSql);
$propStmt->execute($propParams);
$properties = $propStmt->fetchAll();

$agents = $role === 'Admin'
    ? $pdo->query('SELECT a.agent_id, u.name FROM agents a JOIN users u ON u.user_id = a.user_id ORDER BY u.name ASC')->fetchAll()
    : [];

$selectedPropertyId = max(0, (int) ($_GET['property_id'] ?? 0));
$selectedClientId   = max(0, (int) ($_GET['client_id'] ?? 0));
$selectedProperty = null;
foreach ($properties as $property) {
    if ((int) $property['property_id'] === $selectedPropertyId) {
        $selectedProperty = $property;
        break;
    }
}

$weekInput = trim((string) ($_GET['week'] ?? ''));
$weekDay = DateTime::createFromFormat('Y-m-d', $weekInput);
if ($weekDay === false) {
    $weekDay = new DateTime('monday this week');
} else {
    $weekDay = new DateTime($weekDay->format('Y-m-d'));
    if ((int) $weekDay->format('N') !== 1) {
        $weekDay->modify('last monday');
    }
}
$weekStart = $weekDay->format('Y-m-d');
$weekDays = [];
for ($i = 0; $i < 7; $i++) {
    $day = (clone $weekDay)->modify('+' . $i . ' days');
    $weekDays[] = $day;
}

$hours = range(10, 18);

$pageTitle = 'Book a Visit';
$activeNav = 'visits';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title">Book a Visit for a Client</h1>
        <div class="small eh-muted">Choose a client, a property and a free one-hour slot.</div>
    </div>
    <a href="<?= e(base_url(strtolower($role) . '/visits.php')) ?>" class="btn btn-secondary btn-sm">Visit List</a>
</div>

<?php if ($newClient !== null): ?>
    <div class="eh-card eh-card-pad mb-3" style="border-left: 4px solid var(--eh-accent);">
        <h2 class="h6 fw-semibold mb-1">New client account created</h2>
        <p class="small eh-muted mb-2">Give this password to the client. It is shown only once.</p>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <code id="newClientPassword" class="eh-panel px-3 py-2" style="font-size: 1rem;"><?= e((string) $newClient['password']) ?></code>
            <button type="button" class="btn btn-secondary btn-sm" id="copyClientPassword">Copy</button>
        </div>
        <div class="small eh-muted mt-2">Login: <?= e((string) $newClient['email']) ?></div>
    </div>
    <script>
    document.getElementById('copyClientPassword').addEventListener('click', function () {
        navigator.clipboard.writeText(document.getElementById('newClientPassword').textContent).then(function () {
            if (window.ehToast) { ehToast('Password copied.', 'success'); }
        });
    });
    </script>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="alert alert-danger eh-card-pad mb-3">
        <ul class="mb-0 small">
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="eh-card eh-card-pad mb-3">
            <h2 class="h6 fw-semibold mb-3">Who and where</h2>

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="clientSearch">Client</label>
                    <input type="search" class="form-control mb-2" id="clientSearch" placeholder="Search name or e-mail" autocomplete="off">
                    <select class="form-select" id="clientSelect" aria-label="Choose client">
                        <option value="">Choose a client</option>
                        <?php foreach ($clients as $client): ?>
                            <option value="<?= (int) $client['client_id'] ?>"
                                <?= $selectedClientId === (int) $client['client_id'] ? 'selected' : '' ?>>
                                <?= e($client['name'] . ' (' . $client['email'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="propertySelect">Property</label>
                    <select class="form-select" id="propertySelect" aria-label="Choose property">
                        <option value="">Choose an Available property</option>
                        <?php foreach ($properties as $property): ?>
                            <option value="<?= (int) $property['property_id'] ?>"
                                    data-agent="<?= $property['agent_id'] !== null ? (int) $property['agent_id'] : '' ?>"
                                    data-agent-name="<?= e($property['agent_name'] ?? '') ?>"
                                    <?= $selectedPropertyId === (int) $property['property_id'] ? 'selected' : '' ?>>
                                <?= e($property['title'] . ' — ' . $property['locality_name'] . ', ' . $property['city_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <?php if ($role === 'Admin'): ?>
                <div class="mt-3 d-none" id="agentPickerWrap">
                    <label class="form-label" for="agentPick">Assign an agent for this visit</label>
                    <select class="form-select" id="agentPick">
                        <option value="">Choose an agent</option>
                        <?php foreach ($agents as $agent): ?>
                            <option value="<?= (int) $agent['agent_id'] ?>"><?= e($agent['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="small eh-muted mt-1">This property has no assigned agent yet.</div>
                </div>
            <?php endif; ?>

            <div class="alert alert-warning small mt-3 mb-0 d-none" id="noAgentNote">
                <?= $role === 'Owner' ? 'Ask the admin to assign an agent first.' : 'Choose an agent above to continue.' ?>
            </div>
        </div>

        <div class="eh-card eh-card-pad">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <h2 class="h6 fw-semibold mb-0">
                    Week of <?= e($weekDay->format('d M Y')) ?>
                </h2>
                <div class="d-flex gap-2">
                    <a class="btn btn-secondary btn-sm" href="<?= e($pageUrl . '?' . http_build_query([
                        'property_id' => $selectedPropertyId,
                        'client_id' => $selectedClientId,
                        'week' => (clone $weekDay)->modify('-7 days')->format('Y-m-d'),
                    ])) ?>">Previous week</a>
                    <a class="btn btn-secondary btn-sm" href="<?= e($pageUrl . '?' . http_build_query([
                        'property_id' => $selectedPropertyId,
                        'client_id' => $selectedClientId,
                        'week' => (clone $weekDay)->modify('+7 days')->format('Y-m-d'),
                    ])) ?>">Next week</a>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-sm align-middle eh-slot-grid mb-0">
                    <thead>
                        <tr>
                            <th></th>
                            <?php foreach ($weekDays as $day): ?>
                                <th class="small"><?= e($day->format('D d M')) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($hours as $hour): ?>
                            <tr>
                                <th class="small eh-muted" style="white-space: nowrap;"><?= e(date('g:i A', strtotime(sprintf('%02d:00', $hour)))) ?></th>
                                <?php foreach ($weekDays as $day): ?>
                                    <?php
                                    $slotValue = $day->format('Y-m-d') . 'T' . sprintf('%02d:00', $hour);
                                    $slotTime = new DateTime($day->format('Y-m-d') . ' ' . sprintf('%02d:00:00', $hour));
                                    $isPast = $slotTime < new DateTime();
                                    ?>
                                    <td>
                                        <button type="button" class="eh-slot-btn"
                                                data-value="<?= e($slotValue) ?>"
                                                <?= $isPast ? 'disabled' : '' ?>>Open</button>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="small eh-muted mt-2">Grey slots are taken or in the past. A cancelled visit still blocks its slot.</div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="eh-card eh-card-pad mb-3">
            <h2 class="h6 fw-semibold mb-3">Booking</h2>
            <form method="POST" action="<?= e($pageUrl) ?>" id="bookForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="book">
                <input type="hidden" name="client_id" id="bookClientId" value="<?= (int) $selectedClientId ?>">
                <input type="hidden" name="property_id" id="bookPropertyId" value="<?= (int) $selectedPropertyId ?>">
                <input type="hidden" name="agent_id" id="bookAgentId" value="">
                <input type="hidden" name="visit_datetime" id="visitDatetime" value="">

                <div class="small eh-muted">Selected slot</div>
                <div class="fw-semibold mb-3" id="selectedSlot">Choose a slot in the calendar</div>

                <button type="submit" class="btn btn-primary w-100" id="bookSubmit" disabled>Book visit</button>
            </form>
        </div>

        <?php if (in_array($role, ['Admin', 'Agent'], true)): ?>
        <div class="eh-card eh-card-pad">
            <h2 class="h6 fw-semibold mb-1">Add a new client</h2>
            <p class="small eh-muted mb-3">The account is created now and a one-time password is shown.</p>

            <form method="POST" action="<?= e($pageUrl) ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_client">
                <div class="mb-2">
                    <label class="form-label" for="clientName">Name</label>
                    <input type="text" class="form-control form-control-sm" id="clientName" name="name" maxlength="100" required>
                </div>
                <div class="mb-2">
                    <label class="form-label" for="clientEmail">E-mail</label>
                    <input type="email" class="form-control form-control-sm" id="clientEmail" name="email" maxlength="150" required>
                </div>
                <div class="mb-2">
                    <label class="form-label" for="clientPhone">Phone</label>
                    <input type="text" class="form-control form-control-sm" id="clientPhone" name="phone" maxlength="15">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="clientBudget">Preferred budget</label>
                    <input type="number" class="form-control form-control-sm" id="clientBudget" name="preferred_budget" min="0" step="1000">
                </div>
                <button type="submit" class="btn btn-secondary w-100 btn-sm">Create client</button>
            </form>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    var slotsApi = <?= json_encode(base_url('api/booking_slots.php')) ?>;
    var week = <?= json_encode($weekStart) ?>;
    var clientSelect = document.getElementById('clientSelect');
    var propertySelect = document.getElementById('propertySelect');
    var agentPick = document.getElementById('agentPick');
    var agentWrap = document.getElementById('agentPickerWrap');
    var noAgentNote = document.getElementById('noAgentNote');
    var selectedSlot = document.getElementById('selectedSlot');
    var visitInput = document.getElementById('visitDatetime');
    var bookClient = document.getElementById('bookClientId');
    var bookProperty = document.getElementById('bookPropertyId');
    var bookAgent = document.getElementById('bookAgentId');
    var bookSubmit = document.getElementById('bookSubmit');
    var selectedButton = null;

    function syncFromSelects() {
        bookClient.value = clientSelect.value;
        bookProperty.value = propertySelect.value;
        var opt = propertySelect.options[propertySelect.selectedIndex];
        var hasAgent = opt && opt.getAttribute('data-agent');
        if (agentWrap) {
            agentWrap.classList.toggle('d-none', !opt || !!hasAgent);
        }
        if (noAgentNote) {
            noAgentNote.classList.toggle('d-none', !opt || !!hasAgent);
        }
        if (bookAgent && agentPick) { bookAgent.value = agentPick.value; }
    }

    function clearSelection() {
        selectedButton = null;
        visitInput.value = '';
        selectedSlot.textContent = 'Choose a slot in the calendar';
        bookSubmit.disabled = true;
    }

    function loadSlots() {
        clearSelection();
        var propertyId = propertySelect.value;
        var clientId = clientSelect.value;
        if (!propertyId || !clientId) { return; }

        var params = new URLSearchParams({
            property_id: propertyId,
            client_id: clientId,
            week: week
        });
        if (agentPick && agentPick.value) { params.set('agent_id', agentPick.value); }

        fetch(slotsApi + '?' + params.toString(), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.ok) {
                    if (data.no_agent) {
                        if (noAgentNote) { noAgentNote.classList.remove('d-none'); }
                    }
                    return;
                }
                (data.items || []).forEach(function (item) {
                    var btn = document.querySelector('.eh-slot-btn[data-value="' + item.value + '"]');
                    if (!btn) { return; }
                    btn.disabled = item.taken || item.past;
                    btn.classList.toggle('is-taken', item.taken);
                    btn.textContent = item.taken ? 'Taken' : 'Open';
                });
                if (agentPick) {
                    bookAgent.value = agentPick.value || data.agent_id || '';
                }
            })
            .catch(function () {});
    }

    document.querySelectorAll('.eh-slot-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (btn.disabled) { return; }
            if (selectedButton) { selectedButton.classList.remove('is-selected'); }
            selectedButton = btn;
            btn.classList.add('is-selected');
            visitInput.value = btn.getAttribute('data-value');
            selectedSlot.textContent = btn.getAttribute('data-value').replace('T', ' ');
            bookSubmit.disabled = visitInput.value === '';
        });
    });

    function reload() {
        var params = new URLSearchParams();
        if (propertySelect.value) { params.set('property_id', propertySelect.value); }
        if (clientSelect.value) { params.set('client_id', clientSelect.value); }
        params.set('week', week);
        window.location.href = <?= json_encode($pageUrl) ?> + '?' + params.toString();
    }

    propertySelect.addEventListener('change', reload);
    clientSelect.addEventListener('change', reload);

    if (agentPick) {
        agentPick.addEventListener('change', function () {
            bookAgent.value = agentPick.value;
            loadSlots();
        });
    }

    var search = document.getElementById('clientSearch');
    if (search) {
        search.addEventListener('input', function () {
            var q = search.value.toLowerCase();
            Array.prototype.forEach.call(clientSelect.options, function (opt, index) {
                if (index === 0) { return; }
                opt.hidden = q !== '' && opt.textContent.toLowerCase().indexOf(q) === -1;
            });
        });
    }

    syncFromSelects();
    loadSlots();
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
