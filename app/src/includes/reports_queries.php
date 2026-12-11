<?php
declare(strict_types=1);

/**
 * The five reports. Each report is built as ONE prepared SQL statement.
 *
 * @param array{city_id:int,start:string,end:string} $filters
 * @return array<string, array{title:string, description:string, sql:string, params:array, columns:array<string,string>}>
 */
function build_reports(array $filters): array
{
    $cityId = max(0, (int) ($filters['city_id'] ?? 0));
    $start  = (string) ($filters['start'] ?? '');
    $end    = (string) ($filters['end'] ?? '');

    $reports = [];

    // A. Inventory by city and type
    $sqlA = 'SELECT c.city_name, t.type_name, COUNT(*) AS total,
                    SUM(p.status = \'Available\') AS available,
                    SUM(p.status = \'Pending\') AS pending,
                    SUM(p.status IN (\'Sold\', \'Rented\')) AS sold_or_rented
               FROM properties p
               JOIN property_types t ON t.type_id = p.type_id
               JOIN localities l     ON l.locality_id = p.locality_id
               JOIN pincodes pc      ON pc.pincode = l.pincode
               JOIN cities c         ON c.city_id = pc.city_id'
        . ($cityId > 0 ? ' WHERE c.city_id = ?' : '')
        . ' GROUP BY c.city_name, t.type_name
               ORDER BY c.city_name ASC, t.type_name ASC';
    $reports['inventory'] = [
        'title'       => 'A. Inventory by city and type',
        'description' => 'Listing counts for each city and property type.',
        'sql'         => $sqlA,
        'params'      => $cityId > 0 ? [$cityId] : [],
        'columns'     => [
            'city_name' => 'City', 'type_name' => 'Type', 'total' => 'Total',
            'available' => 'Available', 'pending' => 'Pending', 'sold_or_rented' => 'Sold / Rented',
        ],
    ];

    // B. Revenue per city
    $sqlB = 'SELECT c.city_name, COUNT(d.deal_id) AS deals,
                    COALESCE(SUM(d.deal_amount), 0) AS revenue,
                    COALESCE(AVG(d.deal_amount), 0) AS avg_deal
               FROM deals d
               JOIN properties p ON p.property_id = d.property_id
               JOIN localities l ON l.locality_id = p.locality_id
               JOIN pincodes pc  ON pc.pincode = l.pincode
               JOIN cities c     ON c.city_id = pc.city_id
              WHERE d.status <> \'Cancelled\'';
    $paramsB = [];
    if ($cityId > 0) {
        $sqlB .= ' AND c.city_id = ?';
        $paramsB[] = $cityId;
    }
    if ($start !== '') {
        $sqlB .= ' AND d.deal_date >= ?';
        $paramsB[] = $start;
    }
    if ($end !== '') {
        $sqlB .= ' AND d.deal_date <= ?';
        $paramsB[] = $end;
    }
    $sqlB .= ' GROUP BY c.city_name ORDER BY revenue DESC';
    $reports['revenue'] = [
        'title'       => 'B. Revenue per city',
        'description' => 'Deal volume and average deal size for each city.',
        'sql'         => $sqlB,
        'params'      => $paramsB,
        'columns'     => [
            'city_name' => 'City', 'deals' => 'Deals', 'revenue' => 'Revenue (INR)', 'avg_deal' => 'Average deal (INR)',
        ],
    ];

    // C. Top agents by commission
    $sqlC = 'SELECT u.name AS agent_name, a.agency_name,
                    COUNT(DISTINCT d.deal_id) AS deals_closed,
                    COALESCE(SUM(cm.amount), 0) AS total_commission,
                    COALESCE(SUM(IF(cm.paid_status = \'Paid\', cm.amount, 0)), 0) AS paid_commission,
                    COALESCE(SUM(IF(cm.paid_status = \'Pending\', cm.amount, 0)), 0) AS pending_commission
               FROM commissions cm
               JOIN deals d      ON d.deal_id = cm.deal_id
               JOIN agents a     ON a.agent_id = cm.agent_id
               JOIN users u      ON u.user_id = a.user_id
               JOIN properties p ON p.property_id = d.property_id
               JOIN localities l ON l.locality_id = p.locality_id
               JOIN pincodes pc  ON pc.pincode = l.pincode
               JOIN cities c     ON c.city_id = pc.city_id';
    $paramsC = [];
    $whereC  = [];
    if ($cityId > 0) {
        $whereC[] = 'c.city_id = ?';
        $paramsC[] = $cityId;
    }
    if ($start !== '') {
        $whereC[] = 'd.deal_date >= ?';
        $paramsC[] = $start;
    }
    if ($end !== '') {
        $whereC[] = 'd.deal_date <= ?';
        $paramsC[] = $end;
    }
    if ($whereC !== []) {
        $sqlC .= ' WHERE ' . implode(' AND ', $whereC);
    }
    $sqlC .= ' GROUP BY a.agent_id, u.name, a.agency_name ORDER BY total_commission DESC';
    $reports['agents'] = [
        'title'       => 'C. Top agents by commission',
        'description' => 'Commission totals and payout status for each agent.',
        'sql'         => $sqlC,
        'params'      => $paramsC,
        'columns'     => [
            'agent_name' => 'Agent', 'agency_name' => 'Agency', 'deals_closed' => 'Deals',
            'total_commission' => 'Total commission (INR)', 'paid_commission' => 'Paid (INR)',
            'pending_commission' => 'Pending (INR)',
        ],
    ];

    // D. Properties with no inquiries (NOT EXISTS)
    $sqlD = 'SELECT p.property_id, p.title, p.status, t.type_name,
                    l.locality_name, c.city_name, p.created_at
               FROM properties p
               JOIN property_types t ON t.type_id = p.type_id
               JOIN localities l     ON l.locality_id = p.locality_id
               JOIN pincodes pc      ON pc.pincode = l.pincode
               JOIN cities c         ON c.city_id = pc.city_id
              WHERE p.status = \'Available\'
                AND NOT EXISTS (SELECT 1 FROM inquiries i WHERE i.property_id = p.property_id)';
    $paramsD = [];
    if ($cityId > 0) {
        $sqlD .= ' AND c.city_id = ?';
        $paramsD[] = $cityId;
    }
    $sqlD .= ' ORDER BY p.property_id DESC';
    $reports['no_inquiries'] = [
        'title'       => 'D. Properties with no inquiries',
        'description' => 'Available listings that no client has asked about yet (NOT EXISTS).',
        'sql'         => $sqlD,
        'params'      => $paramsD,
        'columns'     => [
            'property_id' => 'ID', 'title' => 'Property', 'status' => 'Status', 'type_name' => 'Type',
            'locality_name' => 'Locality', 'city_name' => 'City', 'created_at' => 'Listed on',
        ],
    ];

    // E. Pending payments per deal
    $sqlE = 'SELECT d.deal_id, p.title, u.name AS client_name, d.deal_type,
                    d.deal_amount,
                    COALESCE(SUM(pm.amount), 0) AS paid,
                    d.deal_amount - COALESCE(SUM(pm.amount), 0) AS pending
               FROM deals d
               JOIN properties p ON p.property_id = d.property_id
               JOIN clients cl   ON cl.client_id = d.client_id
               JOIN users u      ON u.user_id = cl.user_id
               JOIN localities l ON l.locality_id = p.locality_id
               JOIN pincodes pc  ON pc.pincode = l.pincode
               JOIN cities c     ON c.city_id = pc.city_id
               LEFT JOIN payments pm ON pm.deal_id = d.deal_id
              WHERE d.status <> \'Cancelled\'';
    $paramsE = [];
    if ($cityId > 0) {
        $sqlE .= ' AND c.city_id = ?';
        $paramsE[] = $cityId;
    }
    if ($start !== '') {
        $sqlE .= ' AND d.deal_date >= ?';
        $paramsE[] = $start;
    }
    if ($end !== '') {
        $sqlE .= ' AND d.deal_date <= ?';
        $paramsE[] = $end;
    }
    $sqlE .= ' GROUP BY d.deal_id, p.title, u.name, d.deal_type, d.deal_amount
               HAVING pending > 0
               ORDER BY pending DESC';
    $reports['pending_payments'] = [
        'title'       => 'E. Pending payments per deal',
        'description' => 'Deals where the paid total is less than the deal amount.',
        'sql'         => $sqlE,
        'params'      => $paramsE,
        'columns'     => [
            'deal_id' => 'Deal', 'title' => 'Property', 'client_name' => 'Client', 'deal_type' => 'Type',
            'deal_amount' => 'Deal amount (INR)', 'paid' => 'Paid (INR)', 'pending' => 'Pending (INR)',
        ],
    ];

    return $reports;
}

/**
 * Run one report with its parameters.
 *
 * @param array{sql:string, params:array} $report
 * @return array<int, array<string, mixed>>
 */
function run_report(PDO $pdo, array $report): array
{
    $stmt = $pdo->prepare($report['sql']);
    $stmt->execute($report['params']);
    return $stmt->fetchAll();
}
