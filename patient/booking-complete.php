<?php

    // Handles the "Book now" button. All booking rules are checked here on the
    // server (session limit, duplicate booking, past session), so they cannot be
    // bypassed by editing the page in the browser.

    session_start();

    if(empty($_SESSION["user"]) || $_SESSION['usertype']!='p'){
        header("location: ../login.php");
        exit;
    }
    $useremail=$_SESSION["user"];

    //import database
    include("../connection.php");
    $stmt = $database->prepare("select * from patient where pemail=?");
    $stmt->bind_param("s",$useremail);
    $stmt->execute();
    $userfetch=$stmt->get_result()->fetch_assoc();
    $userid= $userfetch["pid"];

    if($_POST && isset($_POST["booknow"])){
        $scheduleid=(int)$_POST["scheduleid"];

        date_default_timezone_set('Asia/Kolkata');
        $today = date('Y-m-d');

        $result = book_appointment($database, $userid, $scheduleid, $today);

        if($result["ok"]){
            header("location: appointment.php?action=booking-added&id=".$result["apponum"]."&titleget=none");
        }else{
            header("location: booking.php?id=".$scheduleid."&error=".urlencode($result["error"]));
        }
        exit;
    }

    header("location: schedule.php");
?>
