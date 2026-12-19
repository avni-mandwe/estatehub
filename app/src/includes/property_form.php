<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db_errors.php';
require_once __DIR__ . '/property_upload.php';
require_once __DIR__ . '/notifications.php';

$user = require_role(['Owner', 'Agent', 'Admin']);
$role = (string) $user['role'];

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

$propertyId   = max(0, (int) ($_POST['property_id'] ?? $_GET['id'] ?? 0));
$isEdit       = $propertyId > 0;
$redirectList = base_url(strtolower($role) . '/properties.php');
$errors       = [];

$onBehalf          = !$isEdit && in_array($role, ['Agent', 'Admin'], true)
    && (string) ($_GET['on_behalf'] ?? '') === '1';
$onBehalfOwnerId   = $onBehalf ? max(0, (int) ($_GET['owner_id'] ?? 0)) : 0;
$onBehalfOwner     = null;
$onBehalfCredentials = null;

if ($onBehalf) {
    $ownerStmt = $pdo->prepare(
        'SELECT o.owner_id, u.name, u.email, u.phone, o.address
           FROM owners o JOIN users u ON u.user_id = o.user_id
          WHERE o.owner_id = ? LIMIT 1'
    );
    $ownerStmt->execute([$onBehalfOwnerId]);
    $onBehalfOwner = $ownerStmt->fetch();
    if ($onBehalfOwner === false) {
        flash('danger', 'Choose an owner first.');
        redirect(base_url('agent/property_new.php'));
    }
    if (isset($_SESSION['_on_behalf_credentials'])
        && (int) ($_SESSION['_on_behalf_credentials']['owner_id'] ?? 0) === $onBehalfOwnerId) {
        $onBehalfCredentials = $_SESSION['_on_behalf_credentials'];
        unset($_SESSION['_on_behalf_credentials']);
    }
}

// ---------------------------------------------------------------------------
// Load the property being edited (and prove it belongs to this user)
// ---------------------------------------------------------------------------
$existingImages = [];
$form = [
    'property_id'  => $propertyId,
    'owner_id'     => $onBehalf ? $onBehalfOwnerId : (int) ($user['owner_id'] ?? 0),
    'type_id'      => 0,
    'city_id'      => 0,
    'pincode'      => '',
    'locality_id'  => 0,
    'title'        => '',
    'description'  => '',
    'area_sqft'    => '',
    'bedrooms'     => 0,
    'price'        => '',
    'agreed_commission_rate' => '',
    'listing_type' => 'Sale',
    'latitude'     => '',
    'longitude'    => '',
];
$selectedAmenities = [];

if ($isEdit) {
    $stmt = $pdo->prepare(
        'SELECT p.*, pc.city_id, l.pincode
           FROM properties p
           JOIN localities l ON l.locality_id = p.locality_id
           JOIN pincodes pc  ON pc.pincode = l.pincode
          WHERE p.property_id = ? LIMIT 1'
    );
    $stmt->execute([$propertyId]);
    $row = $stmt->fetch();

    $allowed = $row !== false && (
        $role === 'Admin'
        || ($role === 'Owner' && (int) $row['owner_id'] === (int) ($user['owner_id'] ?? 0))
        || ($role === 'Agent' && (int) $row['agent_id'] === (int) ($user['agent_id'] ?? 0))
    );

    if (!$allowed) {
        flash('danger', 'Property not found, or it is not yours to edit.');
        redirect($redirectList);
    }

    $form = [
        'property_id'  => (int) $row['property_id'],
        'owner_id'     => (int) $row['owner_id'],
        'type_id'      => (int) $row['type_id'],
        'city_id'      => (int) $row['city_id'],
        'pincode'      => (string) $row['pincode'],
        'locality_id'  => (int) $row['locality_id'],
        'title'        => (string) $row['title'],
        'description'  => (string) ($row['description'] ?? ''),
        'area_sqft'    => (string) $row['area_sqft'],
        'bedrooms'     => (int) $row['bedrooms'],
        'price'        => (string) $row['price'],
        'agreed_commission_rate' => $row['agreed_commission_rate'] !== null ? (string) $row['agreed_commission_rate'] : '',
        'listing_type' => (string) $row['listing_type'],
        'latitude'     => $row['latitude'] !== null ? (string) $row['latitude'] : '',
        'longitude'    => $row['longitude'] !== null ? (string) $row['longitude'] : '',
    ];

    $imgStmt = $pdo->prepare(
        'SELECT image_id, file_path, is_cover FROM property_images WHERE property_id = ? ORDER BY is_cover DESC, image_id ASC'
    );
    $imgStmt->execute([$propertyId]);
    $existingImages = $imgStmt->fetchAll();

    $amStmt = $pdo->prepare('SELECT amenity_id FROM property_amenities WHERE property_id = ?');
    $amStmt->execute([$propertyId]);
    $selectedAmenities = array_map('intval', $amStmt->fetchAll(PDO::FETCH_COLUMN));
}

// ---------------------------------------------------------------------------
// Handle POST (create or update)
// ---------------------------------------------------------------------------
$storedImagePaths = [];

if (is_post()) {
    require_csrf();

    $form['type_id']      = max(0, (int) ($_POST['type_id'] ?? 0));
    $form['city_id']      = max(0, (int) ($_POST['city_id'] ?? 0));
    $form['pincode']      = trim((string) ($_POST['pincode'] ?? ''));
    $form['locality_id']  = max(0, (int) ($_POST['locality_id'] ?? 0));
    $form['title']        = trim((string) ($_POST['title'] ?? ''));
    $form['description']  = trim((string) ($_POST['description'] ?? ''));
    $form['area_sqft']    = trim((string) ($_POST['area_sqft'] ?? ''));
    $form['bedrooms']     = max(0, (int) ($_POST['bedrooms'] ?? 0));
    $form['price']        = trim((string) ($_POST['price'] ?? ''));
    $form['agreed_commission_rate'] = trim((string) ($_POST['agreed_commission_rate'] ?? ''));
    $form['listing_type'] = in_array($_POST['listing_type'] ?? '', ['Sale', 'Rent'], true)
        ? (string) $_POST['listing_type'] : '';
    $form['latitude']     = trim((string) ($_POST['latitude'] ?? ''));
    $form['longitude']    = trim((string) ($_POST['longitude'] ?? ''));
    $postedOwnerId        = max(0, (int) ($_POST['owner_id'] ?? 0));

    $mapLat = $form['latitude'] !== '' && is_numeric($form['latitude']) ? (float) $form['latitude'] : null;
    $mapLng = $form['longitude'] !== '' && is_numeric($form['longitude']) ? (float) $form['longitude'] : null;
    if (($mapLat !== null && ($mapLat < -90 || $mapLat > 90)) || ($mapLng !== null && ($mapLng < -180 || $mapLng > 180))) {
        $errors[] = 'The map pin is outside the valid range.';
        $mapLat = null;
        $mapLng = null;
    }
    if (($mapLat === null) !== ($mapLng === null)) {
        $mapLat = null;
        $mapLng = null;
    }

    if ($form['title'] === '' || mb_strlen($form['title']) > 150) {
        $errors[] = 'Title is required and must be 150 characters or fewer.';
    }
    $typeCheck = $pdo->prepare('SELECT COUNT(*) FROM property_types WHERE type_id = ?');
    $typeCheck->execute([$form['type_id']]);
    if ((int) $typeCheck->fetchColumn() === 0) {
        $errors[] = 'Choose a valid property type.';
    }

    $locStmt = $pdo->prepare(
        'SELECT pc.city_id, l.pincode
           FROM localities l JOIN pincodes pc ON pc.pincode = l.pincode
          WHERE l.locality_id = ? LIMIT 1'
    );
    $locStmt->execute([$form['locality_id']]);
    $locRow = $locStmt->fetch();
    if ($locRow === false || (int) $locRow['city_id'] !== $form['city_id'] || (string) $locRow['pincode'] !== $form['pincode']) {
        $errors[] = 'Choose a city, pincode and locality that match.';
    }

    if (!is_numeric($form['area_sqft']) || (float) $form['area_sqft'] <= 0) {
        $errors[] = 'Area must be a number greater than 0.';
    }
    if (!is_numeric($form['price']) || (float) $form['price'] <= 0) {
        $errors[] = 'Price must be a number greater than 0.';
    }
    if ($form['agreed_commission_rate'] !== ''
        && (!is_numeric($form['agreed_commission_rate'])
            || (float) $form['agreed_commission_rate'] < 0
            || (float) $form['agreed_commission_rate'] > 100)) {
        $errors[] = 'Agreed commission must be empty or a number from 0 to 100.';
    }
    if ($form['bedrooms'] > 20) {
        $errors[] = 'Bedrooms must be 20 or fewer.';
    }
    if ($form['listing_type'] === '') {
        $errors[] = 'Choose Sale or Rent.';
    }

    if ($role === 'Owner') {
        $form['owner_id'] = (int) ($user['owner_id'] ?? 0);
        if ($form['owner_id'] <= 0) {
            $errors[] = 'Your owner profile is missing. Please contact the administrator.';
        }
    } elseif (!$isEdit) {
        $ownerToUse = $onBehalf ? $onBehalfOwnerId : $postedOwnerId;
        $ownerCheck = $pdo->prepare('SELECT COUNT(*) FROM owners WHERE owner_id = ?');
        $ownerCheck->execute([$ownerToUse]);
        if ((int) $ownerCheck->fetchColumn() === 0) {
            $errors[] = 'Choose the owner of this property.';
        }
        $form['owner_id'] = $ownerToUse;
    }

    $amenityIds = array_values(array_unique(array_map(
        'intval',
        is_array($_POST['amenities'] ?? null) ? $_POST['amenities'] : []
    )));

    $existingCount = count($existingImages);
    $newFiles      = normalize_uploaded_files($_FILES['images'] ?? null);
    if ($newFiles !== [] && ($existingCount + count($newFiles)) > property_image_max_count()) {
        $errors[] = 'A property can have at most 5 images. It already has ' . $existingCount . '.';
    }

    if ($errors === []) {
        $number = 0;
        foreach ($newFiles as $file) {
            $number++;
            try {
                $storedImagePaths[] = store_property_image($file, $number);
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
                break;
            }
        }
    }

    if ($errors === []) {
        try {
            $pdo->beginTransaction();

            if ($isEdit) {
                // Plain UPDATE of price so trg_price_audit writes audit_log.
                $upd = $pdo->prepare(
                    'UPDATE properties
                        SET type_id = ?, locality_id = ?, title = ?, description = ?,
                            area_sqft = ?, bedrooms = ?, price = ?, agreed_commission_rate = ?,
                            listing_type = ?, owner_id = ?, latitude = ?, longitude = ?
                      WHERE property_id = ?'
                );
                $upd->execute([
                    $form['type_id'],
                    $form['locality_id'],
                    $form['title'],
                    $form['description'] !== '' ? $form['description'] : null,
                    (float) $form['area_sqft'],
                    $form['bedrooms'],
                    (float) $form['price'],
                    $form['agreed_commission_rate'] !== '' ? (float) $form['agreed_commission_rate'] : null,
                    $form['listing_type'],
                    $form['owner_id'],
                    $mapLat,
                    $mapLng,
                    $propertyId,
                ]);
            } else {
                $ins = $pdo->prepare(
                    "INSERT INTO properties
                        (owner_id, agent_id, type_id, locality_id, title, description,
                         area_sqft, bedrooms, price, agreed_commission_rate, listing_type,
                         listed_by_user_id, owner_confirmed, status, latitude, longitude)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', ?, ?)"
                );
                $ins->execute([
                    $form['owner_id'],
                    $role === 'Agent' ? (int) ($user['agent_id'] ?? 0) : null,
                    $form['type_id'],
                    $form['locality_id'],
                    $form['title'],
                    $form['description'] !== '' ? $form['description'] : null,
                    (float) $form['area_sqft'],
                    $form['bedrooms'],
                    (float) $form['price'],
                    $form['agreed_commission_rate'] !== '' ? (float) $form['agreed_commission_rate'] : null,
                    $form['listing_type'],
                    $onBehalf ? (int) $user['user_id'] : null,
                    $onBehalf ? 0 : 1,
                    $mapLat,
                    $mapLng,
                ]);
                $propertyId = (int) $pdo->lastInsertId();
                $form['property_id'] = $propertyId;
            }

            // Amenities: replace the set with the checked ones.
            $pdo->prepare('DELETE FROM property_amenities WHERE property_id = ?')->execute([$propertyId]);
            if ($amenityIds !== []) {
                $validStmt = $pdo->prepare(
                    'SELECT amenity_id FROM amenities WHERE amenity_id IN (' . implode(',', array_fill(0, count($amenityIds), '?')) . ')'
                );
                $validStmt->execute($amenityIds);
                $validIds = array_map('intval', $validStmt->fetchAll(PDO::FETCH_COLUMN));

                $linkStmt = $pdo->prepare('INSERT INTO property_amenities (property_id, amenity_id) VALUES (?, ?)');
                foreach ($validIds as $amenityId) {
                    $linkStmt->execute([$propertyId, $amenityId]);
                }
            }

            // New images
            $newImageIds = [];
            if ($storedImagePaths !== []) {
                $imgIns = $pdo->prepare(
                    'INSERT INTO property_images (property_id, file_name, file_path, is_cover) VALUES (?, ?, ?, 0)'
                );
                foreach ($storedImagePaths as $path) {
                    $imgIns->execute([$propertyId, basename($path), $path]);
                    $newImageIds[] = (int) $pdo->lastInsertId();
                }
            }

            // Cover image: posted existing image id, else keep current cover, else first image.
            $idStmt = $pdo->prepare('SELECT image_id, is_cover FROM property_images WHERE property_id = ? ORDER BY is_cover DESC, image_id ASC');
            $idStmt->execute([$propertyId]);
            $imageRows = $idStmt->fetchAll();

            $requestedCover = max(0, (int) ($_POST['cover_image_id'] ?? 0));
            $coverId = 0;
            foreach ($imageRows as $imageRow) {
                if ($requestedCover > 0 && (int) $imageRow['image_id'] === $requestedCover) {
                    $coverId = $requestedCover;
                    break;
                }
                if ($coverId === 0 && (int) $imageRow['is_cover'] === 1) {
                    $coverId = (int) $imageRow['image_id'];
                }
            }
            if ($coverId === 0 && $imageRows !== []) {
                $coverId = (int) $imageRows[0]['image_id'];
            }
            if ($coverId > 0) {
                $pdo->prepare('UPDATE property_images SET is_cover = (image_id = ?) WHERE property_id = ?')
                    ->execute([$coverId, $propertyId]);
            }

            $pdo->commit();

            if ($onBehalf) {
                try {
                    $ownerUserStmt = $pdo->prepare(
                        'SELECT u.user_id FROM owners o JOIN users u ON u.user_id = o.user_id WHERE o.owner_id = ? LIMIT 1'
                    );
                    $ownerUserStmt->execute([$form['owner_id']]);
                    $ownerUserId = (int) $ownerUserStmt->fetchColumn();
                    if ($ownerUserId > 0) {
                        notification_create(
                            $pdo,
                            $ownerUserId,
                            'status',
                            'Property listed for you',
                            $role . ' ' . $user['name'] . ' listed a property for you',
                            'owner/properties.php'
                        );
                    }
                } catch (Throwable $e) {
                    // The listing is saved even if the notice fails.
                }
            }

            flash('success', $isEdit ? 'Property updated.' : ($onBehalf ? 'Property submitted for owner confirmation and admin approval.' : 'Property submitted for approval.'));
            redirect($redirectList);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach ($storedImagePaths as $path) {
                $full = dirname(__DIR__) . '/' . $path;
                if (is_file($full)) {
                    @unlink($full);
                }
            }
            $errors[] = $e instanceof PDOException
                ? friendly_db_error($e)
                : 'The property could not be saved. Please try again.';
        }
    }

    // Keep checked amenities after a failed POST.
    $selectedAmenities = $amenityIds ?? [];
}

$cities        = $pdo->query('SELECT city_id, city_name, state FROM cities ORDER BY city_name ASC')->fetchAll();
$propertyTypes = $pdo->query('SELECT type_id, type_name FROM property_types ORDER BY type_name ASC')->fetchAll();
$amenities     = $pdo->query('SELECT amenity_id, amenity_name FROM amenities ORDER BY amenity_name ASC')->fetchAll();
$owners        = [];
if (in_array($role, ['Agent', 'Admin'], true) && !$isEdit && !$onBehalf) {
    $owners = $pdo->query(
        'SELECT o.owner_id, u.name FROM owners o JOIN users u ON u.user_id = o.user_id ORDER BY u.name ASC'
    )->fetchAll();
}

$pageTitle = $isEdit ? 'Edit Property' : ($onBehalf ? 'List a Property for an Owner' : 'Add New Property');
$activeNav = 'properties';
$extraHeadHtml = '<link rel="stylesheet" href="' . e(base_url('assets/css/leaflet.css')) . '">'
    . '<script src="' . e(base_url('assets/js/leaflet.js')) . '"></script>';
require_once __DIR__ . '/header.php';
?>

<div class="eh-page-header">
    <div>
        <h1 class="eh-page-title"><?= e($pageTitle) ?></h1>
        <div class="small eh-muted">New listings stay <strong>Pending</strong> until an Admin approves them.</div>
    </div>
    <a href="<?= e($redirectList) ?>" class="btn btn-secondary btn-sm">Back to My Properties</a>
</div>

<?php if ($onBehalfCredentials !== null): ?>
    <div class="eh-card eh-card-pad mb-3" style="border-left: 4px solid var(--eh-accent);">
        <h2 class="h6 fw-semibold mb-1">New owner account created</h2>
        <p class="small eh-muted mb-2">Share this password with <?= e($onBehalfOwner['name'] ?? 'the owner') ?> now. It is shown only once.</p>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <code id="newOwnerPassword" class="eh-panel px-3 py-2" style="font-size: 1rem;"><?= e((string) $onBehalfCredentials['password']) ?></code>
            <button type="button" class="btn btn-secondary btn-sm" id="copyOwnerPassword">Copy</button>
        </div>
        <div class="small eh-muted mt-2">Login: <?= e((string) $onBehalfCredentials['email']) ?></div>
    </div>
    <script>
    document.getElementById('copyOwnerPassword').addEventListener('click', function () {
        var text = document.getElementById('newOwnerPassword').textContent;
        navigator.clipboard.writeText(text).then(function () {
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

<form method="POST" enctype="multipart/form-data" class="row g-3" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="property_id" value="<?= (int) $form['property_id'] ?>">

    <div class="col-lg-8">
        <div class="eh-card eh-card-pad mb-3">
            <h2 class="h6 fw-semibold mb-3">Property Details</h2>

            <div class="mb-3">
                <label class="form-label" for="title">Title</label>
                <input type="text" class="form-control" id="title" name="title" maxlength="150" required
                       value="<?= e($form['title']) ?>" placeholder="e.g. 3 BHK Apartment in Vijay Nagar">
            </div>

            <div class="mb-3">
                <label class="form-label" for="description">Description</label>
                <textarea class="form-control" id="description" name="description" rows="4"
                          placeholder="Describe the property, condition and nearby facilities."><?= e($form['description']) ?></textarea>
            </div>

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="type_id">Property Type</label>
                    <select class="form-select" id="type_id" name="type_id" required>
                        <option value="">Choose a type</option>
                        <?php foreach ($propertyTypes as $type): ?>
                            <option value="<?= (int) $type['type_id'] ?>"<?= (int) $form['type_id'] === (int) $type['type_id'] ? ' selected' : '' ?>>
                                <?= e($type['type_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="listing_type">Listing Type</label>
                    <select class="form-select" id="listing_type" name="listing_type" required>
                        <option value="Sale"<?= $form['listing_type'] === 'Sale' ? ' selected' : '' ?>>Sale</option>
                        <option value="Rent"<?= $form['listing_type'] === 'Rent' ? ' selected' : '' ?>>Rent</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="area_sqft">Area (sq.ft)</label>
                    <input type="number" class="form-control" id="area_sqft" name="area_sqft" min="1" step="0.01" required
                           value="<?= e($form['area_sqft']) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="bedrooms">Bedrooms</label>
                    <input type="number" class="form-control" id="bedrooms" name="bedrooms" min="0" max="20" step="1"
                           value="<?= (int) $form['bedrooms'] ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="price">Price (INR)</label>
                    <input type="number" class="form-control" id="price" name="price" min="1" step="0.01" required
                           value="<?= e($form['price']) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="agreed_commission_rate">Agreed commission %</label>
                    <input type="number" class="form-control" id="agreed_commission_rate" name="agreed_commission_rate"
                           min="0" max="100" step="0.01" value="<?= e($form['agreed_commission_rate']) ?>"
                           placeholder="Agent default">
                </div>
            </div>
            <div class="small eh-muted mt-2">
                Optional. Leave it empty to use the agent's default rate. The owner pays the commission out of the sale proceeds.
            </div>
        </div>

        <div class="eh-card eh-card-pad mb-3">
            <h2 class="h6 fw-semibold mb-1">Location</h2>
            <p class="small eh-muted mb-3">Pick a city, then its pincode, then the locality.</p>

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="city_id">City</label>
                    <select class="form-select" id="city_id" name="city_id" required>
                        <option value="">Choose a city</option>
                        <?php foreach ($cities as $city): ?>
                            <option value="<?= (int) $city['city_id'] ?>"<?= (int) $form['city_id'] === (int) $city['city_id'] ? ' selected' : '' ?>>
                                <?= e($city['city_name'] . ', ' . $city['state']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="pincode">Pincode</label>
                    <select class="form-select" id="pincode" name="pincode" required
                            data-selected="<?= e($form['pincode']) ?>">
                        <option value="">Choose a city first</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="locality_id">Locality</label>
                    <select class="form-select" id="locality_id" name="locality_id" required
                            data-selected="<?= (int) $form['locality_id'] ?>">
                        <option value="">Choose a pincode first</option>
                    </select>
                </div>
            </div>
        </div>

        <div class="eh-card eh-card-pad mb-3">
            <h2 class="h6 fw-semibold mb-1">Map pin</h2>
            <p class="small eh-muted mb-3">Click the map to drop a pin. It marks the property on search results.</p>
            <div id="pinMap" style="height: 300px; border-radius: 12px; overflow: hidden;" aria-label="Click to place the property on the map"></div>
            <div class="d-flex justify-content-between align-items-center mt-2">
                <span class="small eh-muted" id="pinInfo">No pin yet.</span>
                <button type="button" class="btn btn-secondary btn-sm" id="pinClear">Clear pin</button>
            </div>
            <input type="hidden" name="latitude" id="latitudeInput" value="<?= e($form['latitude']) ?>">
            <input type="hidden" name="longitude" id="longitudeInput" value="<?= e($form['longitude']) ?>">
        </div>

        <div class="eh-card eh-card-pad mb-3">
            <h2 class="h6 fw-semibold mb-3">Amenities</h2>
            <div class="row g-2">
                <?php foreach ($amenities as $amenity): ?>
                    <div class="col-sm-6 col-lg-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="amenities[]"
                                   id="amenity-<?= (int) $amenity['amenity_id'] ?>"
                                   value="<?= (int) $amenity['amenity_id'] ?>"
                                   <?= in_array((int) $amenity['amenity_id'], $selectedAmenities, true) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="amenity-<?= (int) $amenity['amenity_id'] ?>">
                                <?= e($amenity['amenity_name']) ?>
                            </label>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <?php if ($onBehalf): ?>
            <div class="eh-card eh-card-pad mb-3">
                <h2 class="h6 fw-semibold mb-1">Owner</h2>
                <p class="small eh-muted mb-2">This listing is on behalf of this owner. They must confirm it.</p>
                <div class="small fw-semibold"><?= e($onBehalfOwner['name']) ?></div>
                <div class="small eh-muted"><?= e($onBehalfOwner['email']) ?></div>
                <?php if (!empty($onBehalfOwner['phone'])): ?>
                    <div class="small eh-muted"><?= e($onBehalfOwner['phone']) ?></div>
                <?php endif; ?>
            </div>
        <?php elseif (in_array($role, ['Agent', 'Admin'], true) && !$isEdit): ?>
            <div class="eh-card eh-card-pad mb-3">
                <h2 class="h6 fw-semibold mb-3">Owner</h2>
                <label class="form-label" for="owner_id">Property Owner</label>
                <select class="form-select" id="owner_id" name="owner_id" required>
                    <option value="">Choose an owner</option>
                    <?php foreach ($owners as $owner): ?>
                        <option value="<?= (int) $owner['owner_id'] ?>"<?= (int) $form['owner_id'] === (int) $owner['owner_id'] ? ' selected' : '' ?>>
                            <?= e($owner['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <div class="eh-card eh-card-pad mb-3">
            <h2 class="h6 fw-semibold mb-1">Photos</h2>
            <p class="small eh-muted mb-3">JPG, PNG or WebP. Max 2 MB each. Up to 5 images per property.</p>

            <?php if ($existingImages !== []): ?>
                <div class="mb-3">
                    <div class="small fw-semibold mb-2">Saved images — choose the cover</div>
                    <div class="row g-2">
                        <?php foreach ($existingImages as $image): ?>
                            <div class="col-6">
                                <label class="d-block eh-panel p-2 h-100" style="cursor:pointer;">
                                    <img src="<?= e(base_url($image['file_path'])) ?>" alt="Property image"
                                         class="d-block w-100 mb-2" style="border-radius:10px;aspect-ratio:16/10;object-fit:cover;">
                                    <span class="form-check d-flex align-items-center gap-2 m-0">
                                        <input class="form-check-input m-0" type="radio" name="cover_image_id"
                                               value="<?= (int) $image['image_id'] ?>"
                                               <?= (int) $image['is_cover'] === 1 ? 'checked' : '' ?>>
                                        <span class="small">Cover image</span>
                                    </span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <label class="form-label" for="images">Add images</label>
            <input type="file" class="form-control" id="images" name="images[]"
                   accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple
                   <?= count($existingImages) >= property_image_max_count() ? 'disabled' : '' ?>>
            <div class="small eh-muted mt-2">Saved: <?= count($existingImages) ?> of <?= property_image_max_count() ?>.</div>
        </div>

        <div class="eh-card eh-card-pad">
            <button type="submit" class="btn btn-primary w-100 mb-2">
                <?= $isEdit ? 'Save Changes' : 'Submit Property' ?>
            </button>
            <a href="<?= e($redirectList) ?>" class="btn btn-secondary w-100">Cancel</a>
        </div>
    </div>
</form>

<script>
(function () {
    var citySelect = document.getElementById('city_id');
    var pinSelect = document.getElementById('pincode');
    var locSelect = document.getElementById('locality_id');
    var apiUrl = <?= json_encode(base_url('api/locations.php')) ?>;

    function fill(select, items, placeholder, selected) {
        select.innerHTML = '';
        var first = document.createElement('option');
        first.value = '';
        first.textContent = placeholder;
        select.appendChild(first);
        items.forEach(function (item) {
            var opt = document.createElement('option');
            opt.value = String(item.value);
            opt.textContent = item.label;
            if (selected !== null && String(item.value) === String(selected)) {
                opt.selected = true;
            }
            select.appendChild(opt);
        });
    }

    function loadPincodes(cityId, selectedPin) {
        if (!cityId) {
            fill(pinSelect, [], 'Choose a city first', null);
            fill(locSelect, [], 'Choose a pincode first', null);
            return Promise.resolve();
        }
        return fetch(apiUrl + '?action=pincodes&city_id=' + encodeURIComponent(cityId))
            .then(function (r) { return r.json(); })
            .then(function (data) {
                fill(pinSelect, (data && data.items) || [], 'Choose a pincode', selectedPin || null);
            });
    }

    function loadLocalities(cityId, pincode, selectedLoc) {
        if (!cityId || !pincode) {
            fill(locSelect, [], 'Choose a pincode first', null);
            return Promise.resolve();
        }
        return fetch(apiUrl + '?action=localities&city_id=' + encodeURIComponent(cityId) + '&pincode=' + encodeURIComponent(pincode))
            .then(function (r) { return r.json(); })
            .then(function (data) {
                fill(locSelect, (data && data.items) || [], 'Choose a locality', selectedLoc || null);
            });
    }

    citySelect.addEventListener('change', function () {
        loadPincodes(citySelect.value, null).then(function () {
            fill(locSelect, [], 'Choose a pincode first', null);
        });
    });

    pinSelect.addEventListener('change', function () {
        loadLocalities(citySelect.value, pinSelect.value, null);
    });

    if (citySelect.value) {
        var savedPin = pinSelect.getAttribute('data-selected') || '';
        var savedLoc = locSelect.getAttribute('data-selected') || '';
        loadPincodes(citySelect.value, savedPin).then(function () {
            loadLocalities(citySelect.value, pinSelect.value, savedLoc);
        });
    }
})();
</script>

<script>
(function () {
    if (typeof L === 'undefined') return;
    var latInput = document.getElementById('latitudeInput');
    var lngInput = document.getElementById('longitudeInput');
    var info = document.getElementById('pinInfo');
    var map = L.map('pinMap').setView([22.7196, 75.8577], 11);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    var marker = null;
    function showInfo(lat, lng) {
        info.textContent = 'Pin: ' + lat.toFixed(5) + ', ' + lng.toFixed(5);
    }
    function setPin(lat, lng) {
        latInput.value = lat.toFixed(6);
        lngInput.value = lng.toFixed(6);
        showInfo(lat, lng);
        if (marker) {
            marker.setLatLng([lat, lng]);
        } else {
            marker = L.marker([lat, lng], { draggable: true }).addTo(map);
            marker.on('dragend', function () {
                var pos = marker.getLatLng();
                setPin(pos.lat, pos.lng);
            });
        }
    }

    var startLat = parseFloat(latInput.value);
    var startLng = parseFloat(lngInput.value);
    if (!isNaN(startLat) && !isNaN(startLng)) {
        setPin(startLat, startLng);
        map.setView([startLat, startLng], 15);
    }

    map.on('click', function (ev) { setPin(ev.latlng.lat, ev.latlng.lng); });

    document.getElementById('pinClear').addEventListener('click', function () {
        latInput.value = '';
        lngInput.value = '';
        info.textContent = 'No pin yet.';
        if (marker) { map.removeLayer(marker); marker = null; }
    });
})();
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
