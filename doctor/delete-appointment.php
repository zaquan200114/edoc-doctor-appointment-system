<?php
    // Doctor cancels a booking in one of their sessions. The patient is notified.

    session_start();
    include("../connection.php");
    $useremail = require_role("d");

    if(isset($_GET["id"])){
        $appoid = (int)$_GET["id"];
        $appt = get_appointment_details($database, $appoid);

        // Only allow cancelling appointments in this doctor's own sessions
        if($appt && $appt["docemail"] === $useremail){
            cancel_appointment($database, $appoid, "d");
        }
    }
    header("location: appointment.php");
?>
