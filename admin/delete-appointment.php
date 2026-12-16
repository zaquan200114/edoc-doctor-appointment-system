<?php
    // Admin cancels a booking. Both the doctor and the patient are notified.

    session_start();
    include("../connection.php");
    require_role("a");

    if(isset($_GET["id"])){
        cancel_appointment($database, (int)$_GET["id"], "a");
    }
    header("location: appointment.php");
?>
