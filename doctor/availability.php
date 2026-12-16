<?php
/*
 * Doctor: set the weekly availability timetable (which days and hours the
 * doctor works). The admin cannot create sessions outside these hours,
 * and patients can see the timetable on the "All Doctors" page.
 */
session_start();
include("../connection.php");
$useremail = require_role("d");

$stmt = $database->prepare("SELECT docid, docname FROM doctor WHERE docemail = ?");
$stmt->bind_param("s", $useremail);
$stmt->execute();
$doctor = $stmt->get_result()->fetch_assoc();
$docid = (int)$doctor["docid"];
$username = $doctor["docname"];

$days = weekday_names();
$errors = [];
$saved = isset($_GET["saved"]);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $rows = [];
    foreach ($days as $day => $name) {
        $available = isset($_POST["available"][$day]) ? 1 : 0;
        $start = $_POST["start"][$day] ?? "";
        $end = $_POST["end"][$day] ?? "";

        if ($available) {
            if (!preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end)) {
                $errors[] = $name . ": please enter both a start and an end time.";
            } elseif ($start >= $end) {
                $errors[] = $name . ": the end time must be later than the start time.";
            }
        }
        $rows[$day] = [$available, $available ? $start : null, $available ? $end : null];
    }

    if (!$errors) {
        $stmt = $database->prepare(
            "INSERT INTO doctor_availability (docid, day_of_week, is_available, start_time, end_time)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE is_available = VALUES(is_available),
                                     start_time = VALUES(start_time), end_time = VALUES(end_time)"
        );
        foreach ($rows as $day => [$available, $start, $end]) {
            $stmt->bind_param("iiiss", $docid, $day, $available, $start, $end);
            $stmt->execute();
        }
        header("location: availability.php?saved=1");
        exit;
    }
}

$week = get_doctor_availability($database, $docid);
// Keep what the doctor typed if there was a validation error
if ($errors) {
    foreach ($days as $day => $name) {
        $week[$day] = [
            "is_set" => true,
            "is_available" => isset($_POST["available"][$day]) ? 1 : 0,
            "start_time" => $_POST["start"][$day] ?? null,
            "end_time" => $_POST["end"][$day] ?? null,
        ];
    }
}

// Upcoming sessions in the next 7 days, shown under the timetable
date_default_timezone_set('Asia/Kolkata');
$today = date('Y-m-d');
$weekEnd = date('Y-m-d', strtotime('+6 days'));
$stmt = $database->prepare(
    "SELECT s.scheduleid, s.title, s.scheduledate, s.scheduletime, s.nop,
            (SELECT COUNT(*) FROM appointment a WHERE a.scheduleid = s.scheduleid) AS booked
       FROM schedule s WHERE s.docid = ? AND s.scheduledate BETWEEN ? AND ?
      ORDER BY s.scheduledate, s.scheduletime"
);
$stmt->bind_param("iss", $docid, $today, $weekEnd);
$stmt->execute();
$upcoming = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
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
    <title>My Availability</title>
    <style>
        .avail-wrap{ width:93%; margin:20px auto; animation: transitionIn-Y-bottom 0.5s; }
        .avail-table{ width:100%; border-collapse:collapse; }
        .avail-table th{ text-align:left; padding:12px; background:var(--btnice); color:var(--btnnicetext); }
        .avail-table td{ padding:10px 12px; border-bottom:1px solid #eee; }
        .avail-table tr.off td{ color:#999; }
        .avail-table input[type=time]{ padding:6px 8px; border:1px solid #ccc; border-radius:5px; }
        .msg-ok{ background:#e8f8ef; color:#1e8449; padding:12px 16px; border-radius:6px; margin-bottom:15px; }
        .msg-err{ background:#fdecea; color:#c0392b; padding:12px 16px; border-radius:6px; margin-bottom:15px; }
        .section-title{ font-size:18px; font-weight:600; margin:30px 0 10px; }
        .switch{ display:inline-flex; align-items:center; gap:8px; cursor:pointer; }
    </style>
</head>
<body>
<div class="container">
    <?php render_menu("d", "availability.php", $username, $useremail, $database); ?>
    <div class="dash-body">
        <?php render_title_bar("My Weekly Availability", $today); ?>

        <div class="avail-wrap">
            <p style="color:#555;margin-top:0">
                Set the days and hours you are available. The administrator can only schedule your
                sessions inside these hours, and patients can see this timetable.
            </p>

            <?php if ($saved): ?><div class="msg-ok">Your availability has been saved.</div><?php endif; ?>
            <?php if ($errors): ?>
                <div class="msg-err"><b>Please fix the following:</b><br><?php echo implode("<br>", array_map('e', $errors)); ?></div>
            <?php endif; ?>

            <form method="post">
                <table class="avail-table">
                    <tr><th style="width:25%">Day</th><th style="width:20%">Available</th><th>Start time</th><th>End time</th></tr>
                    <?php foreach ($days as $day => $name): $slot = $week[$day]; ?>
                    <tr class="<?php echo $slot["is_available"] ? '' : 'off'; ?>" id="row-<?php echo $day; ?>">
                        <td><b><?php echo $name; ?></b></td>
                        <td>
                            <label class="switch">
                                <input type="checkbox" name="available[<?php echo $day; ?>]" value="1"
                                       onchange="toggleDay(<?php echo $day; ?>, this.checked)"
                                       <?php echo $slot["is_available"] ? 'checked' : ''; ?>>
                                <span><?php echo $slot["is_available"] ? 'Available' : 'Off'; ?></span>
                            </label>
                        </td>
                        <td><input type="time" name="start[<?php echo $day; ?>]" value="<?php echo e(substr((string)$slot["start_time"], 0, 5)); ?>" <?php echo $slot["is_available"] ? '' : 'disabled'; ?>></td>
                        <td><input type="time" name="end[<?php echo $day; ?>]" value="<?php echo e(substr((string)$slot["end_time"], 0, 5)); ?>" <?php echo $slot["is_available"] ? '' : 'disabled'; ?>></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
                <br>
                <button type="submit" class="btn btn-primary" style="padding:10px 30px">Save availability</button>
            </form>

            <div class="section-title">My sessions in the next 7 days</div>
            <table class="avail-table">
                <tr><th>Date</th><th>Day</th><th>Time</th><th>Session</th><th>Booked</th></tr>
                <?php if (!$upcoming): ?>
                    <tr><td colspan="5" style="text-align:center;color:#777">No sessions scheduled in the next 7 days.</td></tr>
                <?php else: foreach ($upcoming as $s): ?>
                    <tr>
                        <td><?php echo e($s["scheduledate"]); ?></td>
                        <td><?php echo $days[(int)date("N", strtotime($s["scheduledate"]))]; ?></td>
                        <td><?php echo e(substr($s["scheduletime"], 0, 5)); ?></td>
                        <td><?php echo e($s["title"]); ?></td>
                        <td><?php echo (int)$s["booked"] . " / " . (int)$s["nop"]; ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </table>
        </div>
    </div>
</div>
<script>
function toggleDay(day, on) {
    var row = document.getElementById('row-' + day);
    row.className = on ? '' : 'off';
    row.querySelectorAll('input[type=time]').forEach(function (i) { i.disabled = !on; });
    row.querySelector('.switch span').textContent = on ? 'Available' : 'Off';
}
</script>
</body>
</html>
