<?php
/*
 * Shared helpers for the new features:
 *   - notifications (cancellation alerts for doctors and patients)
 *   - safe appointment cancellation (logs + notifies)
 *   - booking with a per-session limit
 *   - doctor weekly availability
 *
 * Include after connection.php:  include("../includes/functions.php");
 */

/** Escape text for safe output in HTML. */
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Make sure a user of the given type ('a', 'd' or 'p') is logged in.
 * Sends everyone else to the login page and STOPS the script
 * (the original pages forgot to call exit after header()).
 */
function require_role($usertype)
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION["user"]) || ($_SESSION["usertype"] ?? '') !== $usertype) {
        header("location: ../login.php");
        exit;
    }
    return $_SESSION["user"];
}

/* ------------------------------------------------------------------ */
/*  Notifications                                                      */
/* ------------------------------------------------------------------ */

function add_notification($database, $email, $type, $title, $message)
{
    $stmt = $database->prepare(
        "INSERT INTO notification (recipient_email, recipient_type, title, message) VALUES (?, ?, ?, ?)"
    );
    $stmt->bind_param("ssss", $email, $type, $title, $message);
    return $stmt->execute();
}

function unread_notification_count($database, $email)
{
    $stmt = $database->prepare("SELECT COUNT(*) AS c FROM notification WHERE recipient_email = ? AND is_read = 0");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    return (int)$stmt->get_result()->fetch_assoc()["c"];
}

/* ------------------------------------------------------------------ */
/*  Appointments and sessions                                          */
/* ------------------------------------------------------------------ */

/** Full details of one appointment (patient, doctor and session), or null. */
function get_appointment_details($database, $appoid)
{
    $stmt = $database->prepare(
        "SELECT a.appoid, a.apponum, a.pid, a.scheduleid,
                p.pname, p.pemail,
                s.title, s.scheduledate, s.scheduletime, s.docid,
                d.docname, d.docemail
           FROM appointment a
           JOIN patient  p ON p.pid = a.pid
           JOIN schedule s ON s.scheduleid = a.scheduleid
           JOIN doctor   d ON d.docid = s.docid
          WHERE a.appoid = ?"
    );
    $stmt->bind_param("i", $appoid);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

/**
 * Cancel one appointment: record it in cancellation_log, delete it,
 * and notify the other party.
 *   $cancelled_by: 'p' patient, 'd' doctor, 'a' admin
 *   $reason: optional extra sentence added to the notification
 * Returns true on success, false if the appointment does not exist.
 */
function cancel_appointment($database, $appoid, $cancelled_by, $reason = "")
{
    $appt = get_appointment_details($database, $appoid);
    if (!$appt) {
        return false;
    }

    $log = $database->prepare(
        "INSERT INTO cancellation_log
            (appoid, pid, docid, scheduleid, session_title, scheduledate, scheduletime, apponum, cancelled_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $docid = (int)$appt["docid"];
    $log->bind_param(
        "iiiisssis",
        $appt["appoid"], $appt["pid"], $docid, $appt["scheduleid"],
        $appt["title"], $appt["scheduledate"], $appt["scheduletime"],
        $appt["apponum"], $cancelled_by
    );
    $log->execute();

    $del = $database->prepare("DELETE FROM appointment WHERE appoid = ?");
    $del->bind_param("i", $appoid);
    $del->execute();

    $when = $appt["scheduledate"] . " at " . substr($appt["scheduletime"], 0, 5);
    $session = "\"" . $appt["title"] . "\" on " . $when . " (Appointment No. " . $appt["apponum"] . ")";
    $who = ["p" => "the patient", "d" => "the doctor", "a" => "the administrator"][$cancelled_by] ?? "the system";
    $extra = $reason !== "" ? " " . $reason : "";

    // Patient cancelled -> tell the doctor. Doctor cancelled -> tell the patient.
    // Admin cancelled -> tell both.
    if ($cancelled_by !== "d") {
        add_notification(
            $database, $appt["docemail"], "d", "Appointment cancelled",
            "Patient " . $appt["pname"] . "'s booking for session " . $session . " was cancelled by " . $who . "." . $extra
        );
    }
    if ($cancelled_by !== "p") {
        add_notification(
            $database, $appt["pemail"], "p", "Appointment cancelled",
            "Your booking with Dr. " . $appt["docname"] . " for session " . $session . " was cancelled by " . $who . "." . $extra
        );
    }
    return true;
}

/**
 * Cancel a whole session: every booked appointment is cancelled
 * (and notified) first, then the session itself is removed.
 * Returns the number of appointments that were cancelled.
 */
function cancel_session($database, $scheduleid, $cancelled_by)
{
    $stmt = $database->prepare("SELECT appoid FROM appointment WHERE scheduleid = ?");
    $stmt->bind_param("i", $scheduleid);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    foreach ($rows as $row) {
        cancel_appointment($database, $row["appoid"], $cancelled_by, "The whole session was cancelled.");
    }

    // If the admin removes a session with no bookings, still tell the doctor.
    if ($cancelled_by === "a" && count($rows) === 0) {
        $s = $database->prepare("SELECT s.title, s.scheduledate, s.scheduletime, d.docemail
                                   FROM schedule s JOIN doctor d ON d.docid = s.docid WHERE s.scheduleid = ?");
        $s->bind_param("i", $scheduleid);
        $s->execute();
        if ($info = $s->get_result()->fetch_assoc()) {
            add_notification($database, $info["docemail"], "d", "Session cancelled",
                "Your session \"" . $info["title"] . "\" on " . $info["scheduledate"] . " at "
                . substr($info["scheduletime"], 0, 5) . " was removed by the administrator.");
        }
    }

    $del = $database->prepare("DELETE FROM schedule WHERE scheduleid = ?");
    $del->bind_param("i", $scheduleid);
    $del->execute();
    return count($rows);
}

/* ------------------------------------------------------------------ */
/*  Booking limit per session                                          */
/* ------------------------------------------------------------------ */

/** Highest booking limit the admin may set for one session. */
const MAX_SESSION_CAPACITY = 100;

/** Capacity information for a session: capacity, booked, remaining, full. */
function session_capacity($database, $scheduleid)
{
    $stmt = $database->prepare(
        "SELECT s.nop, (SELECT COUNT(*) FROM appointment a WHERE a.scheduleid = s.scheduleid) AS booked
           FROM schedule s WHERE s.scheduleid = ?"
    );
    $stmt->bind_param("i", $scheduleid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) {
        return null;
    }
    $capacity = (int)$row["nop"];
    $booked = (int)$row["booked"];
    return [
        "capacity"  => $capacity,
        "booked"    => $booked,
        "remaining" => max(0, $capacity - $booked),
        "full"      => $booked >= $capacity,
    ];
}

/** True if this patient already has a booking in this session. */
function patient_has_booking($database, $pid, $scheduleid)
{
    $stmt = $database->prepare("SELECT 1 FROM appointment WHERE pid = ? AND scheduleid = ? LIMIT 1");
    $stmt->bind_param("ii", $pid, $scheduleid);
    $stmt->execute();
    return $stmt->get_result()->num_rows > 0;
}

/**
 * Book a session for a patient, enforcing the rules:
 *   - the session must exist and not be in the past
 *   - a patient may only book the same session once
 *   - bookings may not exceed the session's limit (schedule.nop)
 * A MySQL named lock makes the check-then-insert safe when two
 * patients press "Book now" for the last slot at the same moment.
 *
 * Returns ["ok" => true, "apponum" => n] or ["ok" => false, "error" => code]
 * where code is one of: not-found, past, duplicate, full, locked.
 */
function book_appointment($database, $pid, $scheduleid, $today)
{
    $lockName = "edoc_book_session_" . (int)$scheduleid;
    $lock = $database->query("SELECT GET_LOCK('" . $lockName . "', 5) AS l")->fetch_assoc();
    if ((int)$lock["l"] !== 1) {
        return ["ok" => false, "error" => "locked"];
    }

    try {
        $stmt = $database->prepare("SELECT scheduledate FROM schedule WHERE scheduleid = ?");
        $stmt->bind_param("i", $scheduleid);
        $stmt->execute();
        $session = $stmt->get_result()->fetch_assoc();

        if (!$session) {
            return ["ok" => false, "error" => "not-found"];
        }
        if ($session["scheduledate"] < $today) {
            return ["ok" => false, "error" => "past"];
        }
        if (patient_has_booking($database, $pid, $scheduleid)) {
            return ["ok" => false, "error" => "duplicate"];
        }
        if (session_capacity($database, $scheduleid)["full"]) {
            return ["ok" => false, "error" => "full"];
        }

        // Next appointment number. MAX()+1 instead of COUNT()+1 so numbers
        // never repeat after someone cancels.
        $stmt = $database->prepare("SELECT COALESCE(MAX(apponum), 0) + 1 AS n FROM appointment WHERE scheduleid = ?");
        $stmt->bind_param("i", $scheduleid);
        $stmt->execute();
        $apponum = (int)$stmt->get_result()->fetch_assoc()["n"];

        $stmt = $database->prepare("INSERT INTO appointment (pid, apponum, scheduleid, appodate) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("iiis", $pid, $apponum, $scheduleid, $today);
        $stmt->execute();

        return ["ok" => true, "apponum" => $apponum];
    } finally {
        $database->query("SELECT RELEASE_LOCK('" . $lockName . "')");
    }
}

/** Human-readable text for a booking error code. */
function booking_error_message($code)
{
    $messages = [
        "not-found" => "This session no longer exists.",
        "past"      => "This session has already passed and can no longer be booked.",
        "duplicate" => "You have already booked this session. Each patient can book a session only once.",
        "full"      => "Sorry, this session is fully booked. Please choose another session.",
        "locked"    => "The system is busy. Please try again.",
    ];
    return $messages[$code] ?? "Booking failed. Please try again.";
}

/* ------------------------------------------------------------------ */
/*  Doctor weekly availability                                         */
/* ------------------------------------------------------------------ */

function weekday_names()
{
    return [1 => "Monday", 2 => "Tuesday", 3 => "Wednesday", 4 => "Thursday",
            5 => "Friday", 6 => "Saturday", 7 => "Sunday"];
}

/**
 * A doctor's weekly availability, keyed 1 (Mon) .. 7 (Sun).
 * Days the doctor has not set yet come back as "not set" (is_set = false).
 */
function get_doctor_availability($database, $docid)
{
    $week = [];
    foreach (weekday_names() as $day => $name) {
        $week[$day] = ["is_set" => false, "is_available" => 0, "start_time" => null, "end_time" => null];
    }
    $stmt = $database->prepare(
        "SELECT day_of_week, is_available, start_time, end_time FROM doctor_availability WHERE docid = ?"
    );
    $stmt->bind_param("i", $docid);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $week[(int)$row["day_of_week"]] = [
            "is_set"       => true,
            "is_available" => (int)$row["is_available"],
            "start_time"   => $row["start_time"],
            "end_time"     => $row["end_time"],
        ];
    }
    return $week;
}

/** Short label for one day of availability, e.g. "09:00 - 17:00". */
function availability_label($slot)
{
    if (!$slot["is_set"]) {
        return "Not set";
    }
    if (!$slot["is_available"]) {
        return "Unavailable";
    }
    return substr($slot["start_time"], 0, 5) . " - " . substr($slot["end_time"], 0, 5);
}

/**
 * Check a new session against the doctor's weekly availability.
 * Returns null if it is allowed, or an error message.
 * Doctors who have not set up a timetable yet are not restricted.
 */
function check_session_availability($database, $docid, $date, $time)
{
    $week = get_doctor_availability($database, $docid);
    $anySet = false;
    foreach ($week as $slot) {
        $anySet = $anySet || $slot["is_set"];
    }
    if (!$anySet) {
        return null;
    }

    $day = (int)date("N", strtotime($date));
    $slot = $week[$day];
    $dayName = weekday_names()[$day];

    if (!$slot["is_set"] || !$slot["is_available"]) {
        return "The doctor is not available on " . $dayName . "s.";
    }
    $t = strlen($time) === 5 ? $time . ":00" : $time;
    if ($t < $slot["start_time"] || $t >= $slot["end_time"]) {
        return "The doctor is only available on " . $dayName . "s between "
            . substr($slot["start_time"], 0, 5) . " and " . substr($slot["end_time"], 0, 5) . ".";
    }
    return null;
}
