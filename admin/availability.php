<?php
/*
 * Admin: weekly availability timetable of all doctors (doctors x weekdays),
 * used when arranging sessions. Doctors edit their own rows from their account.
 */
session_start();
include("../connection.php");
$useremail = require_role("a");

$days = weekday_names();
$filterDoc = isset($_GET["docid"]) && $_GET["docid"] !== "" ? (int)$_GET["docid"] : null;

$allDoctors = $database->query("SELECT docid, docname FROM doctor ORDER BY docname")->fetch_all(MYSQLI_ASSOC);
$doctors = $filterDoc === null
    ? $allDoctors
    : array_values(array_filter($allDoctors, function ($d) use ($filterDoc) { return (int)$d["docid"] === $filterDoc; }));

date_default_timezone_set('Asia/Kolkata');
$today = date('Y-m-d');
$todayNum = (int)date('N');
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
    <title>Doctor Availability</title>
    <style>
        .avail-wrap{ width:95%; margin:20px auto; animation: transitionIn-Y-bottom 0.5s; overflow-x:auto; }
        .grid{ width:100%; border-collapse:collapse; min-width:900px; }
        .grid th{ padding:12px 8px; background:var(--btnice); color:var(--btnnicetext); text-align:center; }
        .grid th.today{ background:var(--primarycolor); color:#fff; }
        .grid td{ padding:10px 8px; border:1px solid #eee; text-align:center; font-size:14px; }
        .grid td.doc{ text-align:left; font-weight:600; background:#fafafa; }
        .slot-on{ background:#e8f8ef; color:#1e8449; font-weight:600; }
        .slot-off{ background:#fdecea; color:#c0392b; }
        .slot-unset{ color:#aaa; font-style:italic; }
        .legend span{ display:inline-block; padding:4px 10px; border-radius:4px; margin-right:8px; font-size:13px; }
    </style>
</head>
<body>
<div class="container">
    <?php render_menu("a", "availability.php", "Administrator", $useremail, $database); ?>
    <div class="dash-body">
        <?php render_title_bar("Doctor Availability Timetable", $today); ?>

        <div class="avail-wrap">
            <form method="get" style="display:flex;gap:10px;align-items:center;margin-bottom:15px">
                <label for="docid"><b>Doctor:</b></label>
                <select name="docid" id="docid" class="box filter-container-items" style="width:260px;height:38px;margin:0">
                    <option value="">All doctors</option>
                    <?php foreach ($allDoctors as $d): ?>
                        <option value="<?php echo (int)$d["docid"]; ?>" <?php echo $filterDoc === (int)$d["docid"] ? 'selected' : ''; ?>><?php echo e($d["docname"]); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary" style="padding:10px 25px;margin:0">Filter</button>
                <a href="availability.php" class="non-style-link"><button type="button" class="btn btn-primary-soft" style="padding:10px 20px">Reset</button></a>
            </form>

            <div class="legend" style="margin-bottom:12px">
                <span class="slot-on">Available (hours)</span>
                <span class="slot-off">Unavailable</span>
                <span class="slot-unset" style="border:1px solid #ddd">Not set by doctor</span>
            </div>

            <table class="grid">
                <tr>
                    <th style="text-align:left">Doctor</th>
                    <?php foreach ($days as $num => $name): ?>
                        <th class="<?php echo $num === $todayNum ? 'today' : ''; ?>"><?php echo $name; ?></th>
                    <?php endforeach; ?>
                </tr>
                <?php if (!$doctors): ?>
                    <tr><td colspan="8">No doctors found.</td></tr>
                <?php endif; ?>
                <?php foreach ($doctors as $d): $week = get_doctor_availability($database, $d["docid"]); ?>
                <tr>
                    <td class="doc"><?php echo e($d["docname"]); ?></td>
                    <?php foreach ($days as $num => $name): $slot = $week[$num];
                        $cls = !$slot["is_set"] ? "slot-unset" : ($slot["is_available"] ? "slot-on" : "slot-off"); ?>
                        <td class="<?php echo $cls; ?>"><?php echo e(availability_label($slot)); ?></td>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
            </table>
            <p style="color:#777;font-size:13px;margin-top:12px">
                New sessions can only be added on days and hours where the doctor is available.
                Doctors who have not set a timetable yet are not restricted.
            </p>
        </div>
    </div>
</div>
</body>
</html>
