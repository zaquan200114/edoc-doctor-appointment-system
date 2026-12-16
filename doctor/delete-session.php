<?php
    // Doctor cancels one of their own sessions. Every patient booked
    // in it is notified, and their bookings are cancelled.

    session_start();
    include("../connection.php");
    $useremail = require_role("d");

    if(isset($_GET["id"])){
        $scheduleid = (int)$_GET["id"];

        // Only allow cancelling the doctor's OWN session
        $stmt = $database->prepare("SELECT 1 FROM schedule s JOIN doctor d ON d.docid = s.docid
                                     WHERE s.scheduleid = ? AND d.docemail = ?");
        $stmt->bind_param("is", $scheduleid, $useremail);
        $stmt->execute();
        if($stmt->get_result()->num_rows > 0){
            cancel_session($database, $scheduleid, "d");
        }
    }
    header("location: schedule.php");
?>
