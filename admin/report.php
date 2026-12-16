<?php
/*
 * Admin report: appointments, sessions and cancellations,
 * filtered by date range and by doctor. Can be printed or exported to CSV.
 */
session_start();
include("../connection.php");
$useremail = require_role("a");

date_default_timezone_set('Asia/Kolkata');
$today = date('Y-m-d');

/* ---------- Read and validate the filters ---------- */
$isDate = function ($v) { return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v); };
$from = $isDate($_GET["from"] ?? null) ? $_GET["from"] : date('Y-m-01');   // default: this month
$to   = $isDate($_GET["to"] ?? null)   ? $_GET["to"]   : date('Y-m-t');
$docid = isset($_GET["docid"]) && $_GET["docid"] !== "" ? (int)$_GET["docid"] : null;
$dateField = ($_GET["datefield"] ?? "session") === "booking" ? "booking" : "session";
$filterError = $from > $to ? "The 'From' date must be before the 'To' date." : "";
if ($filterError) {
    [$from, $to] = [$to, $from];
}

$doctors = $database->query("SELECT docid, docname FROM doctor ORDER BY docname")->fetch_all(MYSQLI_ASSOC);
$doctorName = "All doctors";
foreach ($doctors as $d) {
    if ($docid !== null && (int)$d["docid"] === $docid) {
        $doctorName = $d["docname"];
    }
}

/* ---------- Appointments ---------- */
$col = $dateField === "booking" ? "a.appodate" : "s.scheduledate";
$sql = "SELECT a.appoid, a.apponum, a.appodate, p.pname, p.pemail, p.ptel,
               d.docname, s.title, s.scheduledate, s.scheduletime
          FROM appointment a
          JOIN schedule s ON s.scheduleid = a.scheduleid
          JOIN doctor d   ON d.docid = s.docid
          JOIN patient p  ON p.pid = a.pid
         WHERE $col BETWEEN ? AND ?" . ($docid !== null ? " AND d.docid = ?" : "") . "
         ORDER BY s.scheduledate, s.scheduletime, a.apponum";
$stmt = $database->prepare($sql);
$docid !== null ? $stmt->bind_param("ssi", $from, $to, $docid) : $stmt->bind_param("ss", $from, $to);
$stmt->execute();
$appointments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

/* ---------- Per-doctor summary (sessions in the date range) ---------- */
$sql = "SELECT d.docid, d.docname,
               COUNT(DISTINCT s.scheduleid) AS sessions,
               COALESCE(SUM(s.nop), 0) AS capacity,
               COALESCE(SUM((SELECT COUNT(*) FROM appointment a WHERE a.scheduleid = s.scheduleid)), 0) AS booked
          FROM doctor d
          JOIN schedule s ON s.docid = d.docid AND s.scheduledate BETWEEN ? AND ?"
     . ($docid !== null ? " WHERE d.docid = ?" : "") . "
         GROUP BY d.docid, d.docname
         ORDER BY booked DESC, d.docname";
$stmt = $database->prepare($sql);
$docid !== null ? $stmt->bind_param("ssi", $from, $to, $docid) : $stmt->bind_param("ss", $from, $to);
$stmt->execute();
$perDoctor = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

/* ---------- Cancellations ---------- */
$ccol = $dateField === "booking" ? "DATE(c.cancelled_at)" : "c.scheduledate";
$sql = "SELECT c.*, p.pname, d.docname
          FROM cancellation_log c
          LEFT JOIN patient p ON p.pid = c.pid
          LEFT JOIN doctor d  ON d.docid = c.docid
         WHERE $ccol BETWEEN ? AND ?" . ($docid !== null ? " AND c.docid = ?" : "") . "
         ORDER BY c.cancelled_at DESC";
$stmt = $database->prepare($sql);
$docid !== null ? $stmt->bind_param("ssi", $from, $to, $docid) : $stmt->bind_param("ss", $from, $to);
$stmt->execute();
$cancellations = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

/* ---------- Totals ---------- */
$totalAppointments = count($appointments);
$totalSessions = array_sum(array_column($perDoctor, "sessions"));
$totalCapacity = array_sum(array_column($perDoctor, "capacity"));
$totalBooked = array_sum(array_column($perDoctor, "booked"));
$uniquePatients = count(array_unique(array_column($appointments, "pemail")));
$totalCancelled = count($cancellations);
$fillRate = $totalCapacity > 0 ? round($totalBooked / $totalCapacity * 100) : 0;
$whoCancelled = ["a" => "Admin", "d" => "Doctor", "p" => "Patient"];

/* ---------- CSV export (before any HTML is sent) ---------- */
if (($_GET["export"] ?? "") === "csv") {
    header("Content-Type: text/csv; charset=utf-8");
    header("Content-Disposition: attachment; filename=edoc-report-" . $from . "-to-" . $to . ".csv");
    $out = fopen("php://output", "w");
    fputcsv($out, ["eDoc Appointment Report"]);
    fputcsv($out, ["Period", $from . " to " . $to, "Date filter", $dateField === "booking" ? "Booking date" : "Session date"]);
    fputcsv($out, ["Doctor", $doctorName]);
    fputcsv($out, ["Total appointments", $totalAppointments, "Unique patients", $uniquePatients,
                   "Sessions", $totalSessions, "Cancellations", $totalCancelled, "Fill rate %", $fillRate]);
    fputcsv($out, []);
    fputcsv($out, ["Appointment No.", "Patient", "Patient Email", "Telephone", "Doctor", "Session", "Session Date", "Session Time", "Booked On"]);
    foreach ($appointments as $a) {
        fputcsv($out, [$a["apponum"], $a["pname"], $a["pemail"], $a["ptel"], $a["docname"], $a["title"],
                       $a["scheduledate"], substr($a["scheduletime"], 0, 5), $a["appodate"]]);
    }
    fputcsv($out, []);
    fputcsv($out, ["Cancelled Appointments"]);
    fputcsv($out, ["Patient", "Doctor", "Session", "Session Date", "Cancelled By", "Cancelled At"]);
    foreach ($cancellations as $c) {
        fputcsv($out, [$c["pname"], $c["docname"], $c["session_title"], $c["scheduledate"],
                       $whoCancelled[$c["cancelled_by"]] ?? $c["cancelled_by"], $c["cancelled_at"]]);
    }
    fclose($out);
    exit;
}

$query = http_build_query(["from" => $from, "to" => $to, "docid" => $docid ?? "", "datefield" => $dateField]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/animations.css">
    <link rel="stylesheet" href="../css/main.css">
    <link rel="stylesheet" href="../css/admin.css">
    <title>Reports</title>
    <style>
        .rep{ width:95%; margin:15px auto; animation: transitionIn-Y-bottom 0.5s; }
        .filters{ display:flex; flex-wrap:wrap; gap:12px; align-items:flex-end; padding:16px; border:1px solid #e6e6e6; border-radius:8px; }
        .filters label{ display:block; font-size:13px; color:#555; margin-bottom:4px; font-weight:600; }
        .filters input, .filters select{ height:38px; padding:0 10px; border:1px solid #ccc; border-radius:5px; font-size:14px; }
        .cards{ display:flex; gap:14px; flex-wrap:wrap; margin:20px 0; }
        .card{ flex:1; min-width:150px; border:1px solid #e6e6e6; border-radius:8px; padding:16px; }
        .card .num{ font-size:30px; font-weight:700; color:var(--primarycolor); }
        .card .lbl{ font-size:13px; color:#666; margin-top:4px; }
        .rep h3{ margin:28px 0 10px; }
        .rt{ width:100%; border-collapse:collapse; font-size:14px; }
        .rt th{ background:var(--btnice); color:var(--btnnicetext); padding:10px; text-align:left; }
        .rt td{ padding:9px 10px; border-bottom:1px solid #eee; }
        .rt tr:hover td{ background:#fafcff; }
        .bar{ height:8px; background:#eee; border-radius:4px; overflow:hidden; min-width:80px; }
        .bar span{ display:block; height:100%; background:var(--primarycolor); }
        .empty{ text-align:center; color:#888; padding:20px; }
        .print-head{ display:none; }
        .msg-err{ background:#fdecea; color:#c0392b; padding:10px 14px; border-radius:6px; margin-top:10px; }
        @media print {
            .menu, .filters, .no-print{ display:none !important; }
            .dash-body{ width:100% !important; margin:0 !important; }
            .print-head{ display:block; }
            .rep{ width:100%; animation:none; }
            .card{ border:1px solid #999; }
        }
    </style>
</head>
<body>
<div class="container">
    <?php render_menu("a", "report.php", "Administrator", $useremail, $database); ?>
    <div class="dash-body">
        <div class="no-print"><?php render_title_bar("Reports", $today); ?></div>

        <div class="rep">
            <div class="print-head">
                <h2 style="margin:0">eDoc - Appointment Report</h2>
                <p>Generated on <?php echo e(date('Y-m-d H:i')); ?></p>
            </div>

            <form method="get" class="filters">
                <div>
                    <label for="from">From</label>
                    <input type="date" id="from" name="from" value="<?php echo e($from); ?>" required>
                </div>
                <div>
                    <label for="to">To</label>
                    <input type="date" id="to" name="to" value="<?php echo e($to); ?>" required>
                </div>
                <div>
                    <label for="datefield">Filter dates by</label>
                    <select id="datefield" name="datefield">
                        <option value="session" <?php echo $dateField === 'session' ? 'selected' : ''; ?>>Session date</option>
                        <option value="booking" <?php echo $dateField === 'booking' ? 'selected' : ''; ?>>Booking date</option>
                    </select>
                </div>
                <div>
                    <label for="docid">Doctor</label>
                    <select id="docid" name="docid" style="min-width:200px">
                        <option value="">All doctors</option>
                        <?php foreach ($doctors as $d): ?>
                            <option value="<?php echo (int)$d["docid"]; ?>" <?php echo $docid === (int)$d["docid"] ? 'selected' : ''; ?>><?php echo e($d["docname"]); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <button type="submit" class="btn btn-primary" style="padding:10px 25px">Generate Report</button>
                </div>
                <div style="margin-left:auto;display:flex;gap:8px">
                    <a href="report.php" class="non-style-link"><button type="button" class="btn btn-primary-soft" style="padding:10px 18px">Reset</button></a>
                    <a href="report.php?<?php echo e($query); ?>&export=csv" class="non-style-link"><button type="button" class="btn btn-primary-soft" style="padding:10px 18px">Export CSV</button></a>
                    <button type="button" class="btn btn-primary-soft" style="padding:10px 18px" onclick="window.print()">Print</button>
                </div>
            </form>
            <?php if ($filterError): ?><div class="msg-err"><?php echo e($filterError); ?> The dates were swapped for you.</div><?php endif; ?>

            <p style="color:#555;margin-top:14px">
                Showing <b><?php echo e($doctorName); ?></b>, <?php echo $dateField === 'booking' ? 'booked' : 'session dates'; ?>
                from <b><?php echo e($from); ?></b> to <b><?php echo e($to); ?></b>.
            </p>

            <div class="cards">
                <div class="card"><div class="num"><?php echo $totalAppointments; ?></div><div class="lbl">Appointments</div></div>
                <div class="card"><div class="num"><?php echo $uniquePatients; ?></div><div class="lbl">Unique patients</div></div>
                <div class="card"><div class="num"><?php echo $totalSessions; ?></div><div class="lbl">Sessions (by session date)</div></div>
                <div class="card"><div class="num"><?php echo $fillRate; ?>%</div><div class="lbl">Places filled (<?php echo $totalBooked; ?> / <?php echo $totalCapacity; ?>)</div></div>
                <div class="card"><div class="num" style="color:#c0392b"><?php echo $totalCancelled; ?></div><div class="lbl">Cancellations</div></div>
            </div>

            <h3>Summary by doctor</h3>
            <table class="rt">
                <tr><th>Doctor</th><th>Sessions</th><th>Booked</th><th>Booking limit</th><th style="width:25%">Places filled</th></tr>
                <?php if (!$perDoctor): ?>
                    <tr><td colspan="5" class="empty">No sessions in this period.</td></tr>
                <?php else: foreach ($perDoctor as $r): $pct = $r["capacity"] > 0 ? round($r["booked"] / $r["capacity"] * 100) : 0; ?>
                    <tr>
                        <td><?php echo e($r["docname"]); ?></td>
                        <td><?php echo (int)$r["sessions"]; ?></td>
                        <td><?php echo (int)$r["booked"]; ?></td>
                        <td><?php echo (int)$r["capacity"]; ?></td>
                        <td><div style="display:flex;align-items:center;gap:8px"><div class="bar" style="flex:1"><span style="width:<?php echo min(100, $pct); ?>%"></span></div><?php echo $pct; ?>%</div></td>
                    </tr>
                <?php endforeach; endif; ?>
            </table>

            <h3>Appointments (<?php echo $totalAppointments; ?>)</h3>
            <table class="rt">
                <tr><th>No.</th><th>Patient</th><th>Telephone</th><th>Doctor</th><th>Session</th><th>Session date</th><th>Time</th><th>Booked on</th></tr>
                <?php if (!$appointments): ?>
                    <tr><td colspan="8" class="empty">No appointments match these filters.</td></tr>
                <?php else: foreach ($appointments as $a): ?>
                    <tr>
                        <td><?php echo (int)$a["apponum"]; ?></td>
                        <td><?php echo e($a["pname"]); ?></td>
                        <td><?php echo e($a["ptel"]); ?></td>
                        <td><?php echo e($a["docname"]); ?></td>
                        <td><?php echo e($a["title"]); ?></td>
                        <td><?php echo e($a["scheduledate"]); ?></td>
                        <td><?php echo e(substr($a["scheduletime"], 0, 5)); ?></td>
                        <td><?php echo e($a["appodate"]); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </table>

            <h3>Cancelled appointments (<?php echo $totalCancelled; ?>)</h3>
            <table class="rt">
                <tr><th>Patient</th><th>Doctor</th><th>Session</th><th>Session date</th><th>Cancelled by</th><th>Cancelled at</th></tr>
                <?php if (!$cancellations): ?>
                    <tr><td colspan="6" class="empty">No cancellations in this period.</td></tr>
                <?php else: foreach ($cancellations as $c): ?>
                    <tr>
                        <td><?php echo e($c["pname"] ?? "(deleted patient)"); ?></td>
                        <td><?php echo e($c["docname"] ?? "(deleted doctor)"); ?></td>
                        <td><?php echo e($c["session_title"]); ?></td>
                        <td><?php echo e($c["scheduledate"]); ?></td>
                        <td><?php echo e($whoCancelled[$c["cancelled_by"]] ?? $c["cancelled_by"]); ?></td>
                        <td><?php echo e($c["cancelled_at"]); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </table>
            <br><br>
        </div>
    </div>
</div>
</body>
</html>
