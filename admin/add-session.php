<?php
    // Admin adds a session. Checks the booking limit and the doctor's
    // weekly availability before saving.

    session_start();
    include("../connection.php");
    require_role("a");

    if($_POST){
        $title = trim($_POST["title"] ?? "");
        $docid = (int)($_POST["docid"] ?? 0);
        $nop   = (int)($_POST["nop"] ?? 0);
        $date  = $_POST["date"] ?? "";
        $time  = $_POST["time"] ?? "";

        date_default_timezone_set('Asia/Kolkata');
        $error = null;
        if($title === "" || $docid <= 0){
            $error = "Please enter a session title and choose a doctor.";
        }elseif($nop < 1 || $nop > MAX_SESSION_CAPACITY){
            $error = "The booking limit must be between 1 and " . MAX_SESSION_CAPACITY . " patients.";
        }elseif(!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < date('Y-m-d')){
            $error = "Please choose a valid session date (today or later).";
        }elseif(!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time)){
            $error = "Please choose a valid session time.";
        }else{
            $error = check_session_availability($database, $docid, $date, $time);
        }

        if($error !== null){
            header("location: schedule.php?action=add-session&id=none&error=1&errmsg=" . urlencode($error));
            exit;
        }

        $stmt = $database->prepare("insert into schedule (docid,title,scheduledate,scheduletime,nop) values (?,?,?,?,?)");
        $stmt->bind_param("isssi", $docid, $title, $date, $time, $nop);
        $stmt->execute();
        header("location: schedule.php?action=session-added&title=" . urlencode($title));
        exit;
    }
    header("location: schedule.php");
?>
