<?php
/*
 * Notifications page shared by doctors and patients.
 * The including file sets $role ('d' or 'p') before including this.
 */

session_start();
include(__DIR__ . "/../connection.php");
$useremail = require_role($role);

if ($role === "d") {
    $stmt = $database->prepare("SELECT docname AS name FROM doctor WHERE docemail = ?");
} else {
    $stmt = $database->prepare("SELECT pname AS name FROM patient WHERE pemail = ?");
}
$stmt->bind_param("s", $useremail);
$stmt->execute();
$username = $stmt->get_result()->fetch_assoc()["name"] ?? "";

// Mark as read (one, or all). POST so a link preview cannot change anything.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST["mark_all"])) {
        $stmt = $database->prepare("UPDATE notification SET is_read = 1 WHERE recipient_email = ?");
        $stmt->bind_param("s", $useremail);
        $stmt->execute();
    } elseif (isset($_POST["mark_one"])) {
        $nid = (int)$_POST["mark_one"];
        $stmt = $database->prepare("UPDATE notification SET is_read = 1 WHERE nid = ? AND recipient_email = ?");
        $stmt->bind_param("is", $nid, $useremail);
        $stmt->execute();
    }
    header("location: notifications.php");
    exit;
}

$show = ($_GET["show"] ?? "all") === "unread" ? "unread" : "all";
$sql = "SELECT nid, title, message, is_read, created_at FROM notification WHERE recipient_email = ?"
     . ($show === "unread" ? " AND is_read = 0" : "")
     . " ORDER BY created_at DESC, nid DESC";
$stmt = $database->prepare($sql);
$stmt->bind_param("s", $useremail);
$stmt->execute();
$notifications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$unread = unread_notification_count($database, $useremail);

date_default_timezone_set('Asia/Kolkata');
$today = date('Y-m-d');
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
    <title>Notifications</title>
    <style>
        .notif-list{ width:93%; margin:20px auto; animation: transitionIn-Y-bottom 0.5s; }
        .notif-item{ display:flex; gap:16px; align-items:flex-start; border:1px solid #e6e6e6; border-radius:8px;
                     padding:16px 20px; margin-bottom:12px; background:#fff; }
        .notif-item.unread{ border-left:5px solid var(--primarycolor); background:#f4f9fe; }
        .notif-item .body{ flex:1; }
        .notif-item h4{ margin:0 0 6px 0; font-size:16px; }
        .notif-item p{ margin:0; color:#444; line-height:1.5; }
        .notif-item .time{ font-size:13px; color:#888; margin-top:8px; }
        .notif-tabs a{ margin-right:10px; }
        .notif-empty{ text-align:center; padding:60px 0; color:#777; }
    </style>
</head>
<body>
<div class="container">
    <?php render_menu($role, "notifications.php", $username, $useremail, $database); ?>
    <div class="dash-body">
        <?php render_title_bar("Notifications", $today); ?>

        <div class="notif-list">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:15px">
                <div class="notif-tabs">
                    <a href="?show=all" class="non-style-link"><button class="btn <?php echo $show === 'all' ? 'btn-primary' : 'btn-primary-soft'; ?>" style="padding:8px 20px">All</button></a>
                    <a href="?show=unread" class="non-style-link"><button class="btn <?php echo $show === 'unread' ? 'btn-primary' : 'btn-primary-soft'; ?>" style="padding:8px 20px">Unread (<?php echo $unread; ?>)</button></a>
                </div>
                <?php if ($unread > 0): ?>
                <form method="post" style="margin:0">
                    <button type="submit" name="mark_all" value="1" class="btn btn-primary-soft" style="padding:8px 20px">Mark all as read</button>
                </form>
                <?php endif; ?>
            </div>

            <?php if (count($notifications) === 0): ?>
                <div class="notif-empty">
                    <img src="../img/notfound.svg" width="20%" alt=""><br><br>
                    <?php echo $show === "unread" ? "You have no unread notifications." : "You have no notifications yet."; ?>
                </div>
            <?php else: foreach ($notifications as $n): ?>
                <div class="notif-item <?php echo $n["is_read"] ? '' : 'unread'; ?>">
                    <img src="../img/icons/notification<?php echo $n["is_read"] ? '' : '-hover'; ?>.svg" width="28" alt="">
                    <div class="body">
                        <h4><?php echo e($n["title"]); ?></h4>
                        <p><?php echo e($n["message"]); ?></p>
                        <div class="time"><?php echo e(date("d M Y, H:i", strtotime($n["created_at"]))); ?></div>
                    </div>
                    <?php if (!$n["is_read"]): ?>
                    <form method="post" style="margin:0">
                        <button type="submit" name="mark_one" value="<?php echo (int)$n["nid"]; ?>" class="btn btn-primary-soft" style="padding:6px 14px;font-size:13px">Mark as read</button>
                    </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>
</body>
</html>
