<?php
/*
 * Shared page layout pieces: the side menu for each role.
 * Used by the new pages; the older pages call menu_extra_rows() to get
 * just the new menu entries.
 */

/** Menu entries for each role: [file, css icon class, label]. */
function menu_items($role)
{
    if ($role === "a") {
        return [
            ["index.php", "dashbord", "Dashboard"],
            ["doctors.php", "doctor", "Doctors"],
            ["schedule.php", "schedule", "Schedule"],
            ["appointment.php", "appoinment", "Appointment"],
            ["patient.php", "patient", "Patients"],
            ["report.php", "report", "Reports"],
            ["availability.php", "availability", "Availability"],
        ];
    }
    if ($role === "d") {
        return [
            ["index.php", "dashbord", "Dashboard"],
            ["appointment.php", "appoinment", "My Appointments"],
            ["schedule.php", "session", "My Sessions"],
            ["patient.php", "patient", "My Patients"],
            ["availability.php", "availability", "My Availability"],
            ["notifications.php", "notification", "Notifications"],
            ["settings.php", "settings", "Settings"],
        ];
    }
    return [
        ["index.php", "home", "Home"],
        ["doctors.php", "doctor", "All Doctors"],
        ["schedule.php", "session", "Scheduled Sessions"],
        ["appointment.php", "appoinment", "My Bookings"],
        ["notifications.php", "notification", "Notifications"],
        ["settings.php", "settings", "Settings"],
    ];
}

/** HTML for one menu row. */
function menu_row($file, $icon, $label, $active, $badge = 0)
{
    $tdClass = "menu-btn menu-icon-" . $icon . ($active ? " menu-active menu-icon-" . $icon . "-active" : "");
    $aClass = "non-style-link-menu" . ($active ? " non-style-link-menu-active" : "");
    $badgeHtml = $badge > 0 ? '<span class="notif-badge">' . $badge . '</span>' : "";
    return '
                <tr class="menu-row">
                    <td class="' . $tdClass . '">
                        <a href="' . $file . '" class="' . $aClass . '"><div><p class="menu-text">' . e($label) . $badgeHtml . '</p></div></a>
                    </td>
                </tr>';
}

/** Full side menu (profile box + entries) for the new pages. */
function render_menu($role, $activeFile, $displayName, $email, $database)
{
    $badge = $role === "a" ? 0 : unread_notification_count($database, $email);
    echo '
        <div class="menu">
            <table class="menu-container" border="0">
                <tr>
                    <td style="padding:10px" colspan="2">
                        <table border="0" class="profile-container">
                            <tr>
                                <td width="30%" style="padding-left:20px" >
                                    <img src="../img/user.png" alt="" width="100%" style="border-radius:50%">
                                </td>
                                <td style="padding:0px;margin:0px;">
                                    <p class="profile-title">' . e(substr($displayName, 0, 13)) . '</p>
                                    <p class="profile-subtitle">' . e(substr($email, 0, 22)) . '</p>
                                </td>
                            </tr>
                            <tr>
                                <td colspan="2">
                                    <a href="../logout.php" ><input type="button" value="Log out" class="logout-btn btn-primary-soft btn"></a>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>';
    foreach (menu_items($role) as $item) {
        echo menu_row($item[0], $item[1], $item[2], $item[0] === $activeFile,
                      $item[0] === "notifications.php" ? $badge : 0);
    }
    echo '
            </table>
        </div>';
}

/**
 * Only the NEW menu entries, for the original pages that have their own
 * hard-coded menu. Admin: Reports, Availability. Doctor: My Availability,
 * Notifications. Patient: Notifications.
 */
function menu_extra_rows($role, $database)
{
    $email = $_SESSION["user"] ?? "";
    $html = "";
    if ($role === "a") {
        $html .= menu_row("report.php", "report", "Reports", false);
        $html .= menu_row("availability.php", "availability", "Availability", false);
    } elseif ($role === "d") {
        $html .= menu_row("availability.php", "availability", "My Availability", false);
        $html .= menu_row("notifications.php", "notification", "Notifications", false, unread_notification_count($database, $email));
    } else {
        $html .= menu_row("notifications.php", "notification", "Notifications", false, unread_notification_count($database, $email));
    }
    return $html;
}

/** Small read-only table of one doctor's week (used in doctor detail popups). */
function availability_table_html($week)
{
    $html = '<table style="width:100%;border-collapse:collapse;font-size:14px">';
    foreach (weekday_names() as $day => $name) {
        $slot = $week[$day];
        $color = !$slot["is_set"] ? "#999" : ($slot["is_available"] ? "#1e8449" : "#c0392b");
        $html .= '<tr><td style="padding:4px 8px;border-bottom:1px solid #eee;width:45%">' . $name . '</td>'
               . '<td style="padding:4px 8px;border-bottom:1px solid #eee;color:' . $color . ';font-weight:600">'
               . e(availability_label($slot)) . '</td></tr>';
    }
    return $html . '</table>';
}

/** The page title bar used across the app (title on the left, today's date on the right). */
function render_title_bar($title, $today)
{
    echo '
            <table border="0" width="100%" style="border-spacing:0;margin:0;padding:0;margin-top:25px;">
                <tr>
                    <td>
                        <p style="font-size:23px;padding-left:12px;font-weight:600;margin-left:20px;">' . e($title) . '</p>
                    </td>
                    <td width="15%">
                        <p style="font-size:14px;color:rgb(119,119,119);padding:0;margin:0;text-align:right;">Today\'s Date</p>
                        <p class="heading-sub12" style="padding:0;margin:0;">' . e($today) . '</p>
                    </td>
                    <td width="10%">
                        <button class="btn-label" style="display:flex;justify-content:center;align-items:center;"><img src="../img/calendar.svg" width="100%"></button>
                    </td>
                </tr>
            </table>';
}
