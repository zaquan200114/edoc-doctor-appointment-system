<?php
    // Patient cancels one of their own bookings. The doctor is notified.

    session_start();
    include("../connection.php");
    $useremail = require_role("p");

    if(isset($_GET["id"])){
        $appoid = (int)$_GET["id"];
        $appt = get_appointment_details($database, $appoid);

        // Only allow cancelling the patient's OWN appointment
        if($appt && $appt["pemail"] === $useremail){
            cancel_appointment($database, $appoid, "p");
            header("location: appointment.php?action=cancelled");
            exit;
        }
    }
    header("location: appointment.php");
?>
