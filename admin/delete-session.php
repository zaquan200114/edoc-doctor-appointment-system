<?php
    // Admin removes a session. The doctor and every booked patient are notified.

    session_start();
    include("../connection.php");
    require_role("a");

    if(isset($_GET["id"])){
        cancel_session($database, (int)$_GET["id"], "a");
    }
    header("location: schedule.php");
?>
