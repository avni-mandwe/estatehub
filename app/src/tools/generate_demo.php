<?php
declare(strict_types=1);

/**
 * Demo data generator (CLI only).
 * Run: docker compose exec web php tools/generate_demo.php
 *
 * Adds 4 cities, 6 agents, 8 owners, 15 clients, 60 properties with images and
 * amenities, 20 inquiries, 15 visits and 8 deals (via sp_close_deal) with
 * later instalments. Safe to run once; it exits if demo users already exist.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script runs from the command line only.');
}

require_once __DIR__ . '/../includes/notifications.php';

/** @var PDO $pdo */
$pdo = require __DIR__ . '/../config/db.php';

/**
 * Add the rows that show the notification, commission, payout and booking
 * features. Every insert/update checks for an existing marker first, so the
 * whole demo generator can run again without making duplicates.
 */
function demo_feature_data(PDO $pdo): void
{
    $adminUserId = (int) $pdo->query("SELECT user_id FROM users WHERE role = 'Admin' ORDER BY user_id LIMIT 1")->fetchColumn();
    $agentRow = $pdo->query(
        "SELECT a.agent_id, a.user_id FROM agents a JOIN users u ON u.user_id = a.user_id
          WHERE u.email = 'agent1@estatehub.test' LIMIT 1"
    )->fetch();
    $ownerRow = $pdo->query(
        "SELECT o.owner_id, o.user_id FROM owners o JOIN users u ON u.user_id = o.user_id
          WHERE u.email = 'owner1@estatehub.test' LIMIT 1"
    )->fetch();
    $clientRow = $pdo->query(
        "SELECT c.client_id, c.user_id FROM clients c JOIN users u ON u.user_id = c.user_id
          WHERE u.email = 'client1@estatehub.test' LIMIT 1"
    )->fetch();

    if ($agentRow === false || $ownerRow === false || $clientRow === false) {
        fwrite(STDERR, "Feature demo rows skipped: demo accounts are missing.\n");
        return;
    }

    $agentId = (int) $agentRow['agent_id'];
    $agentUserId = (int) $agentRow['user_id'];
    $ownerId = (int) $ownerRow['owner_id'];
    $ownerUserId = (int) $ownerRow['user_id'];
    $clientId = (int) $clientRow['client_id'];
    $clientUserId = (int) $clientRow['user_id'];

    $favoriteStmt = $pdo->prepare('INSERT IGNORE INTO favorites (client_id, property_id) VALUES (?, ?)');
    $dealCheck = $pdo->prepare('SELECT COUNT(*) FROM deals WHERE property_id = ?');
    $propertyStmt = $pdo->prepare(
        'SELECT property_id, owner_id, agent_id, listing_type, price, status
           FROM properties WHERE property_id = ? LIMIT 1'
    );
    $rateStmt = $pdo->prepare('UPDATE properties SET agreed_commission_rate = ? WHERE property_id = ?');
    $call = $pdo->prepare('CALL sp_close_deal(?, ?, ?, ?, ?, ?, ?, ?)');

    // Three favorites go through a real deal. One rent and two sale deals
    // keep the owner and commission rows realistic.
    $dealTargets = [[3, 3.75], [8, 4.25], [2, 1.75]];
    foreach ($dealTargets as [$propertyId, $agreedRate]) {
        $favoriteStmt->execute([$clientId, $propertyId]);
        $propertyStmt->execute([$propertyId]);
        $property = $propertyStmt->fetch();
        if ($property === false) {
            continue;
        }

        $rateStmt->execute([$agreedRate, $propertyId]);
        if ((int) $property['agent_id'] <= 0 || $property['status'] !== 'Available') {
            continue;
        }
        $dealCheck->execute([$propertyId]);
        if ((int) $dealCheck->fetchColumn() > 0) {
            continue;
        }

        $amount = $property['listing_type'] === 'Rent'
            ? round((float) $property['price'] * 11, 2)
            : (float) $property['price'];
        $firstPayment = round($amount * 0.20, 2);

        try {
            $call->execute([
                $propertyId,
                $clientId,
                (int) $property['agent_id'],
                $property['listing_type'],
                $amount,
                $firstPayment,
                'Bank Transfer',
                $property['listing_type'] === 'Rent' ? 'Rent' : 'Booking',
            ]);
            $call->closeCursor();
        } catch (Throwable $e) {
            fwrite(STDERR, 'Deal skipped for property ' . $propertyId . ': ' . $e->getMessage() . "\n");
        }
    }

    // Price drop on a favorite. The status/price trigger sends the notice.
    $favoriteStmt->execute([$clientId, 1]);
    $priceNotice = $pdo->prepare(
        "SELECT COUNT(*) FROM notifications n
           JOIN clients c ON c.user_id = n.user_id
          WHERE c.client_id = ? AND n.title = 'Price dropped' AND n.link = 'property.php?id=1'"
    );
    $priceNotice->execute([$clientId]);
    if ((int) $priceNotice->fetchColumn() === 0) {
        $pdo->prepare('UPDATE properties SET price = ROUND(price * 0.94, 2) WHERE property_id = 1')
            ->execute();
    }

    // Two agent-listed properties: one confirmed by the owner, one waiting.
    $listingCheck = $pdo->prepare('SELECT property_id FROM properties WHERE title = ? LIMIT 1');
    $listingInsert = $pdo->prepare(
        "INSERT INTO properties
            (owner_id, agent_id, listed_by_user_id, owner_confirmed, type_id, locality_id,
             title, description, area_sqft, bedrooms, price, agreed_commission_rate,
             listing_type, status, latitude, longitude)
         VALUES (?, ?, ?, ?, 1, 1, ?, ?, 1200, 3, ?, ?, 'Sale', 'Pending', 22.7533, 75.8937)"
    );
    $imageInsert = $pdo->prepare(
        'INSERT INTO property_images (property_id, file_name, file_path, is_cover) VALUES (?, ?, ?, 1)'
    );
    $listingDefs = [
        ['Demo: agent listed and owner confirmed', 1, 6200000.00, 2.75],
        ['Demo: agent listed, waiting for owner', 0, 5400000.00, 3.50],
    ];
    foreach ($listingDefs as [$title, $confirmed, $price, $rate]) {
        $listingCheck->execute([$title]);
        if ((int) $listingCheck->fetchColumn() > 0) {
            continue;
        }
        $listingInsert->execute([
            $ownerId, $agentId, $agentUserId, $confirmed,
            $title, 'Demo listing created by an agent for the owner.',
            $price, $rate,
        ]);
        $newPropertyId = (int) $pdo->lastInsertId();
        $imageInsert->execute([$newPropertyId, 'p01.jpg', 'assets/img/seed/p01.jpg']);

        $noticeCheck = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = ? AND link = ?');
        $noticeCheck->execute([$ownerUserId, 'Property listed for you', 'owner/properties.php']);
        if ((int) $noticeCheck->fetchColumn() === 0) {
            $pdo->prepare(
                "INSERT INTO notifications (user_id, type, title, message, link)
                 VALUES (?, 'status', 'Property listed for you', ?, 'owner/properties.php')"
            )->execute([$ownerUserId, 'Agent1 listed a property for you: ' . $title]);
        }
    }

    // Visits booked by Admin, Owner and Agent. Use free future slots.
    $slotProperty = $pdo->query(
        "SELECT property_id, agent_id, owner_id FROM properties
          WHERE status = 'Available' AND agent_id IS NOT NULL
          ORDER BY property_id LIMIT 1"
    )->fetch();
    if ($slotProperty !== false) {
        $slotPropertyId = (int) $slotProperty['property_id'];
        $slotAgentId = (int) $slotProperty['agent_id'];
        $slotOwnerUserId = (int) $pdo->query(
            'SELECT u.user_id FROM owners o JOIN users u ON u.user_id = o.user_id WHERE o.owner_id = ' . (int) $slotProperty['owner_id']
        )->fetchColumn();

        $adminPreferred = strtotime('tomorrow 08:00');
        if ($adminPreferred - time() > 24 * 3600) {
            $adminPreferred = strtotime('today 18:00');
        }
        if ($adminPreferred <= time()) {
            $adminPreferred = time() + 3600;
        }

        $roleBookings = [
            ['Admin', $adminUserId, 'client1@estatehub.test', $adminPreferred],
            ['Owner', $ownerUserId, 'client2@estatehub.test', strtotime('+2 days 11:00')],
            ['Agent', $agentUserId, 'client3@estatehub.test', strtotime('+3 days 12:00')],
        ];
        $bookedCheck = $pdo->prepare(
            "SELECT COUNT(*) FROM site_visits
              WHERE booked_by_role = ? AND property_id = ? AND status = 'Scheduled' AND visit_datetime > NOW()"
        );
        $slotCheck = $pdo->prepare(
            'SELECT COUNT(*) FROM site_visits WHERE (agent_id = ? AND visit_datetime = ?) OR (client_id = ? AND visit_datetime = ?)'
        );
        $clientIdStmt = $pdo->prepare('SELECT client_id FROM clients cl JOIN users u ON u.user_id = cl.user_id WHERE u.email = ? LIMIT 1');
        $visitInsert = $pdo->prepare(
            "INSERT INTO site_visits (property_id, client_id, agent_id, visit_datetime, status, booked_by_user_id, booked_by_role)
             VALUES (?, ?, ?, ?, 'Scheduled', ?, ?)"
        );
        foreach ($roleBookings as [$bookedRole, $bookedBy, $clientEmail, $preferredTime]) {
            $bookedCheck->execute([$bookedRole, $slotPropertyId]);
            if ((int) $bookedCheck->fetchColumn() > 0) {
                continue;
            }
            $clientIdStmt->execute([$clientEmail]);
            $visitClientId = (int) $clientIdStmt->fetchColumn();
            if ($visitClientId <= 0) {
                continue;
            }

            $when = $preferredTime;
            $placed = false;
            for ($attempt = 0; $attempt < 6; $attempt++) {
                $datetime = date('Y-m-d H:i:s', $when);
                $slotCheck->execute([$slotAgentId, $datetime, $visitClientId, $datetime]);
                if ((int) $slotCheck->fetchColumn() === 0) {
                    $visitInsert->execute([
                        $slotPropertyId, $visitClientId, $slotAgentId,
                        $datetime, $bookedBy, $bookedRole,
                    ]);
                    $placed = true;
                    break;
                }
                $when += 3600;
            }
            if (!$placed) {
                fwrite(STDERR, 'Visit skipped for role ' . $bookedRole . ": no free slot.\n");
            }
        }

    }

    // Payouts: release the property 3 payout and leave another Pending.
    $paidPayoutStmt = $pdo->prepare(
        'SELECT op.payout_id FROM owner_payouts op JOIN deals d ON d.deal_id = op.deal_id
          WHERE d.property_id = 3 LIMIT 1'
    );
    $paidPayoutStmt->execute();
    $paidPayoutId = (int) $paidPayoutStmt->fetchColumn();
    if ($paidPayoutId > 0) {
        $pdo->prepare("UPDATE owner_payouts SET status = 'Paid', paid_on = CURDATE() WHERE payout_id = ? AND status = 'Pending'")
            ->execute([$paidPayoutId]);
        $paidCommissionStmt = $pdo->prepare(
            'SELECT c.commission_id FROM commissions c JOIN deals d ON d.deal_id = c.deal_id
              WHERE d.property_id = 3 LIMIT 1'
        );
        $paidCommissionStmt->execute();
        $paidCommissionId = (int) $paidCommissionStmt->fetchColumn();
        if ($paidCommissionId > 0) {
            $pdo->prepare("UPDATE commissions SET paid_status = 'Paid', payment_ref = 'DEMO-AGREED-RATE' WHERE commission_id = ? AND paid_status = 'Pending'")
                ->execute([$paidCommissionId]);
        }
    }

    // Guarantee at least one notification for every role.
    $roleNotices = [
        [$adminUserId, 'Admin', 'admin/properties.php'],
        [$agentUserId, 'Agent', 'agent/commissions.php'],
        [$ownerUserId, 'Owner', 'owner/payouts.php'],
        [$clientUserId, 'Client', 'client/favorites.php'],
    ];
    $noticeCheck = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = ?');
    foreach ($roleNotices as [$userId, $roleLabel, $link]) {
        if ($userId <= 0) {
            continue;
        }
        $noticeCheck->execute([$userId, 'Demo data ready']);
        if ((int) $noticeCheck->fetchColumn() === 0) {
            $pdo->prepare(
                "INSERT INTO notifications (user_id, type, title, message, link)
                 VALUES (?, 'status', 'Demo data ready', ?, ?)"
            )->execute([$userId, 'Demo notifications for the ' . $roleLabel . ' role are ready.', $link]);
        }
    }

    try {
        $created = notifications_send_visit_reminders($pdo);
        if ($created > 0) {
            echo "Visit reminders created: {$created}\n";
        }
    } catch (Throwable $e) {
        fwrite(STDERR, 'Visit reminders skipped: ' . $e->getMessage() . "\n");
    }
}

mt_srand(20261211);

$check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
$check->execute(['agent4@estatehub.test']);
if ((int) $check->fetchColumn() > 0) {
    echo "Base demo data already exists. Ensuring feature demo rows.\n";
    demo_feature_data($pdo);
    echo "Feature demo rows are ready.\n";
    exit(0);
}

$seedDir = dirname(__DIR__) . '/assets/img/seed';
$seedImages = [];
for ($i = 1; $i <= 12; $i++) {
    $name = sprintf('p%02d.jpg', $i);
    if (is_file($seedDir . '/' . $name)) {
        $seedImages[] = 'assets/img/seed/' . $name;
    }
}
if ($seedImages === []) {
    exit("Seed images not found in assets/img/seed.\n");
}

$passwordHash = password_hash('Password@123', PASSWORD_DEFAULT);
$pdo->beginTransaction();

try {
    // ------------------------------------------------------------------
    // Cities, pincodes and localities
    // ------------------------------------------------------------------
    $cities = [
        ['Nagpur', 'Maharashtra', [
            ['Dharampeth', '440010', 21.1400, 79.0600],
            ['Sadar', '440001', 21.1550, 79.0800],
            ['Manish Nagar', '440037', 21.0950, 79.0520],
        ]],
        ['Mumbai', 'Maharashtra', [
            ['Andheri West', '400058', 19.1197, 72.8468],
            ['Bandra East', '400051', 19.0600, 72.8500],
            ['Powai', '400076', 19.1176, 72.9060],
        ]],
        ['Ahmedabad', 'Gujarat', [
            ['Navrangpura', '380009', 23.0360, 72.5610],
            ['Bopal', '380058', 23.0300, 72.4700],
            ['Satellite', '380015', 23.0300, 72.5100],
        ]],
        ['Lucknow', 'Uttar Pradesh', [
            ['Gomti Nagar', '226010', 26.8520, 81.0060],
            ['Hazratganj', '226001', 26.8500, 80.9450],
            ['Alambagh', '226005', 26.8100, 80.8900],
        ]],
    ];

    $cityStmt  = $pdo->prepare('INSERT INTO cities (city_name, state) VALUES (?, ?)');
    $pinStmt   = $pdo->prepare('INSERT INTO pincodes (pincode, city_id) VALUES (?, ?)');
    $localStmt = $pdo->prepare('INSERT INTO localities (locality_name, pincode) VALUES (?, ?)');

    $localities = [];
    foreach ($cities as [$cityName, $state, $places]) {
        $cityStmt->execute([$cityName, $state]);
        $newCityId = (int) $pdo->lastInsertId();

        foreach ($places as [$locality, $pincode, $lat, $lng]) {
            $pinStmt->execute([$pincode, $newCityId]);
            $localStmt->execute([$locality, $pincode]);
            $localities[] = [
                'city_id'   => $newCityId,
                'locality'  => $locality,
                'pincode'   => $pincode,
                'lat'       => $lat,
                'lng'       => $lng,
                'locality_id' => (int) $pdo->lastInsertId(),
            ];
        }
    }

    // ------------------------------------------------------------------
    // Users: 6 agents, 8 owners, 15 clients
    // ------------------------------------------------------------------
    $userStmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, phone, role) VALUES (?, ?, ?, ?, ?)');
    $first = ['Aarav', 'Vivaan', 'Diya', 'Isha', 'Kabir', 'Meera', 'Rohan', 'Sara', 'Dev', 'Nisha',
              'Arjun', 'Priya', 'Karan', 'Tara', 'Manav', 'Riya', 'Aditya', 'Neha', 'Yash', 'Pooja',
              'Harsh', 'Sneha', 'Nikhil', 'Ananya', 'Rahul', 'Kavya', 'Vikram', 'Shreya', 'Sameer'];
    $last  = ['Sharma', 'Patel', 'Reddy', 'Iyer', 'Kulkarni', 'Nair', 'Gupta', 'Bose'];

    $agents = [];
    for ($i = 4; $i <= 9; $i++) {
        $name = $first[($i * 3) % count($first)] . ' ' . $last[$i % count($last)];
        $userStmt->execute([$name, "agent{$i}@estatehub.test", $passwordHash, '98765000' . $i, 'Agent']);
        $userId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO agents (user_id, license_no, commission_rate, agency_name) VALUES (?, ?, ?, ?)')
            ->execute([$userId, 'MH-AGT-' . (1000 + $i), 1.50 + (($i % 5) * 0.75), 'EstateHub Agency ' . ($i - 3)]);
        $agents[] = (int) $pdo->lastInsertId();
    }

    $owners = [];
    for ($i = 4; $i <= 11; $i++) {
        $name = $first[($i + 4) % count($first)] . ' ' . $last[($i + 2) % count($last)];
        $userStmt->execute([$name, "owner{$i}@estatehub.test", $passwordHash, '97654000' . $i, 'Owner']);
        $userId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO owners (user_id, address) VALUES (?, ?)')
            ->execute([$userId, 'Address line ' . $i . ', India']);
        $owners[] = (int) $pdo->lastInsertId();
    }
    $existingOwners = $pdo->query('SELECT owner_id FROM owners WHERE owner_id NOT IN (SELECT owner_id FROM owners WHERE owner_id > 3) ORDER BY owner_id')->fetchAll(PDO::FETCH_COLUMN);
    $owners = array_values(array_unique(array_merge(array_map('intval', $existingOwners), $owners)));

    $clients = [];
    for ($i = 5; $i <= 19; $i++) {
        $name = $first[($i * 5) % count($first)] . ' ' . $last[($i + 5) % count($last)];
        $userStmt->execute([$name, "client{$i}@estatehub.test", $passwordHash, '96543000' . $i, 'Client']);
        $userId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO clients (user_id, preferred_budget) VALUES (?, ?)')
            ->execute([$userId, mt_rand(1, 30) * 500000]);
        $clients[] = (int) $pdo->lastInsertId();
    }
    $existingClients = array_map('intval', $pdo->query('SELECT client_id FROM clients WHERE client_id <= 4')->fetchAll(PDO::FETCH_COLUMN));
    $clients = array_values(array_unique(array_merge($existingClients, $clients)));

    $agentsAll = array_map('intval', $pdo->query('SELECT agent_id FROM agents ORDER BY agent_id')->fetchAll(PDO::FETCH_COLUMN));
    $typeIds   = array_map('intval', $pdo->query('SELECT type_id FROM property_types')->fetchAll(PDO::FETCH_COLUMN));
    $amenityIds = array_map('intval', $pdo->query('SELECT amenity_id FROM amenities')->fetchAll(PDO::FETCH_COLUMN));

    // ------------------------------------------------------------------
    // 60 properties
    // ------------------------------------------------------------------
    $floorPlan = [
        ['Flat', 2, 900, 1400, 3500000, 9500000],
        ['Flat', 3, 1150, 1800, 5500000, 14000000],
        ['Villa', 4, 2000, 3600, 12000000, 30000000],
        ['Plot', 0, 1200, 4000, 2500000, 12000000],
        ['Shop', 0, 300, 900, 2200000, 9000000],
        ['Office', 0, 700, 2200, 4000000, 18000000],
        ['Row House', 3, 1400, 2400, 4500000, 16000000],
    ];
    $rentValues = [12000, 15000, 18000, 22000, 26000, 32000, 45000, 60000, 85000];
    $imageIndices = range(0, count($seedImages) - 1);

    $propertyStmt = $pdo->prepare(
        'INSERT INTO properties (owner_id, agent_id, type_id, locality_id, title, description,
                                 area_sqft, bedrooms, price, listing_type, status, latitude, longitude)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $imageStmt = $pdo->prepare(
        'INSERT INTO property_images (property_id, file_name, file_path, is_cover) VALUES (?, ?, ?, ?)'
    );
    $amenityStmt = $pdo->prepare('INSERT INTO property_amenities (property_id, amenity_id) VALUES (?, ?)');

    $statusPool = array_merge(array_fill(0, 40, 'Available'), array_fill(0, 8, 'Pending'),
        array_fill(0, 6, 'Sold'), array_fill(0, 4, 'Rented'), array_fill(0, 2, 'Booked'));
    shuffle($statusPool);

    $newPropertyIds = [];
    for ($n = 0; $n < 60; $n++) {
        $plan     = $floorPlan[array_rand($floorPlan)];
        [$typeName, $beds, $minArea, $maxArea, $minSale, $maxSale] = $plan;
        $typeId   = (int) $pdo->query('SELECT type_id FROM property_types WHERE type_name = ' . $pdo->quote($typeName))->fetchColumn();
        $locality = $localities[array_rand($localities)];
        $ownerId  = $owners[array_rand($owners)];
        $agentId  = (mt_rand(1, 10) === 1) ? null : $agentsAll[array_rand($agentsAll)];
        $area     = mt_rand($minArea, $maxArea);
        $rent     = mt_rand(1, 10) <= 3;
        $price    = $rent ? $rentValues[array_rand($rentValues)] : mt_rand($minSale / 1000, $maxSale / 1000) * 1000;
        $status   = $statusPool[$n];
        $title    = $beds > 0
            ? sprintf('%d BHK %s in %s', $beds, $typeName, $locality['locality'])
            : sprintf('%s in %s', $typeName, $locality['locality']);

        $propertyStmt->execute([
            $ownerId,
            $agentId,
            $typeId,
            $locality['locality_id'],
            $title,
            'Well connected property near schools, markets and public transport. Demo listing generated for testing.',
            $area,
            $beds,
            $price,
            $rent ? 'Rent' : 'Sale',
            $status,
            $locality['lat'] + (mt_rand(-80, 80) / 10000),
            $locality['lng'] + (mt_rand(-80, 80) / 10000),
        ]);
        $propertyId = (int) $pdo->lastInsertId();
        $newPropertyIds[] = $propertyId;

        shuffle($imageIndices);
        $count = mt_rand(3, 5);
        for ($img = 0; $img < $count; $img++) {
            $path = $seedImages[$imageIndices[$img]];
            $imageStmt->execute([$propertyId, basename($path), $path, $img === 0 ? 1 : 0]);
        }

        shuffle($amenityIds);
        foreach (array_slice($amenityIds, 0, mt_rand(2, 4)) as $amenityId) {
            $amenityStmt->execute([$propertyId, $amenityId]);
        }
    }

    // ------------------------------------------------------------------
    // 20 inquiries
    // ------------------------------------------------------------------
    $inquiryStmt = $pdo->prepare(
        'INSERT INTO inquiries (property_id, client_id, message, status, created_at) VALUES (?, ?, ?, ?, ?)'
    );
    $inquiryTargets = $pdo->query("SELECT property_id FROM properties WHERE status = 'Available' ORDER BY RAND() LIMIT 20")->fetchAll(PDO::FETCH_COLUMN);
    $messages = [
        'Is the price negotiable?',
        'Can I visit this weekend?',
        'Is a loan possible for this property?',
        'How old is the building?',
        'Are there any monthly maintenance charges?',
    ];
    $inquiryStatuses = ['Open', 'Open', 'Replied', 'Closed'];
    foreach ($inquiryTargets as $index => $targetId) {
        $inquiryStmt->execute([
            (int) $targetId,
            $clients[array_rand($clients)],
            $messages[$index % count($messages)],
            $inquiryStatuses[$index % count($inquiryStatuses)],
            date('Y-m-d H:i:s', strtotime('-' . mt_rand(1, 40) . ' days')),
        ]);
    }

    // ------------------------------------------------------------------
    // 15 visits (future, unique agent/time and client/time)
    // ------------------------------------------------------------------
    $visitStmt = $pdo->prepare(
        'INSERT INTO site_visits (property_id, client_id, agent_id, visit_datetime, status) VALUES (?, ?, ?, ?, ?)'
    );
    $visitTargets = $pdo->query(
        "SELECT property_id, agent_id FROM properties WHERE status = 'Available' AND agent_id IS NOT NULL ORDER BY RAND() LIMIT 15"
    )->fetchAll();
    $used = [];
    $visitsMade = 0;
    $day = 0;
    foreach ($visitTargets as $target) {
        if ($visitsMade >= 15) {
            break;
        }
        $day++;
        $slot = sprintf('%02d:00:00', 9 + ($day % 8));
        $clientId = $clients[$day % count($clients)];
        $when = date('Y-m-d', strtotime('+' . (2 + $day) . ' days')) . ' ' . $slot;
        $key = $target['agent_id'] . '|' . $when;
        $clientKey = $clientId . '|' . $when;
        if (isset($used[$key]) || isset($used[$clientKey])) {
            $when = date('Y-m-d', strtotime('+' . (3 + $day) . ' days')) . ' ' . $slot;
            $key = $target['agent_id'] . '|' . $when;
            $clientKey = $clientId . '|' . $when;
            if (isset($used[$key]) || isset($used[$clientKey])) {
                continue;
            }
        }
        $used[$key] = true;
        $used[$clientKey] = true;
        $visitStmt->execute([(int) $target['property_id'], $clientId, (int) $target['agent_id'], $when, 'Scheduled']);
        $visitsMade++;
    }

    // sp_close_deal commits its own transaction, so finish this one first.
    $pdo->commit();

    // ------------------------------------------------------------------
    // 8 deals through sp_close_deal, then later instalments
    // ------------------------------------------------------------------
    $dealTargets = $pdo->query(
        "SELECT p.property_id, p.agent_id, p.listing_type, p.price
           FROM properties p
          WHERE p.status = 'Available' AND p.agent_id IS NOT NULL
            AND p.property_id NOT IN (SELECT property_id FROM deals)
          ORDER BY RAND()
          LIMIT 8"
    )->fetchAll();

    $call = $pdo->prepare('CALL sp_close_deal(?, ?, ?, ?, ?, ?, ?, ?)');
    $paymentStmt = $pdo->prepare(
        'INSERT INTO payments (deal_id, amount, payment_date, mode, payment_type) VALUES (?, ?, ?, ?, ?)'
    );
    $modes = ['Cash', 'UPI', 'Bank Transfer', 'Cheque', 'Card'];
    $dealsMade = 0;

    foreach ($dealTargets as $index => $target) {
        // A rent deal is booked as 11 months of rent, not one month.
        // A sale deal uses the full property price.
        $amount = $target['listing_type'] === 'Rent'
            ? round((float) $target['price'] * 11, 2)
            : (float) $target['price'];
        $firstPayment = round($amount * 0.25, 2);
        $call->execute([
            (int) $target['property_id'],
            $clients[$index % count($clients)],
            (int) $target['agent_id'],
            $target['listing_type'],
            $amount,
            $firstPayment,
            $modes[$index % count($modes)],
            'Booking',
        ]);
        $call->closeCursor();

        $dealId = (int) $pdo->query('SELECT MAX(deal_id) FROM deals')->fetchColumn();
        $dealsMade++;

        $paid = $firstPayment;
        $instalments = mt_rand(1, 2);
        for ($x = 1; $x <= $instalments; $x++) {
            $remaining = $amount - $paid;
            if ($remaining <= 1000) {
                break;
            }
            $chunk = round(min($remaining * 0.4, $remaining), 2);
            $paymentStmt->execute([
                $dealId,
                $chunk,
                date('Y-m-d', strtotime('-' . mt_rand(1, 20) . ' days')),
                $modes[($index + $x) % count($modes)],
                'Instalment',
            ]);
            $paid += $chunk;
        }
    }

    echo "Demo data created.\n";
    foreach (['cities', 'localities', 'pincodes', 'users', 'agents', 'owners', 'clients',
              'properties', 'property_images', 'inquiries', 'site_visits', 'deals', 'payments'] as $table) {
        echo str_pad($table, 18) . $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn() . "\n";
    }
    echo "Deals closed: {$dealsMade}\n";

    demo_feature_data($pdo);
    echo "Feature demo rows are ready.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Demo generation failed: ' . $e->getMessage() . "\n");
    exit(1);
}
