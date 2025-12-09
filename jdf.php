<?php
// jdf.php - تابع تبدیل تاریخ میلادی به شمسی
function jdate($format, $timestamp = '', $none = '', $time_zone = 'Asia/Tehran', $tr_num = 'fa') {
    $T_sec = 0;
    if ($time_zone != 'local') date_default_timezone_set(($time_zone == '') ? 'Asia/Tehran' : $time_zone);
    $ts = $T_sec + (($timestamp == '' or $timestamp == 'now') ? time() : tr_num($timestamp));
    $date = explode('_', date('H_i_s_j_n_Y_w_z', $ts));
    list($j_y, $j_m, $j_d) = gregorian_to_jalali($date[5], $date[4], $date[3]);
    $doy = ($j_m < 7) ? (($j_m - 1) * 31) + $j_d - 1 : (($j_m - 7) * 30) + $j_d + 185;
    $kab = (((($j_y % 33) % 4) - 1) == (int)(($j_y % 33) * 0.05)) ? 1 : 0;
    $sl = strlen($format);
    $out = '';
    for ($i = 0; $i < $sl; $i++) {
        $sub = substr($format, $i, 1);
        if ($sub == '\\') {
            $out .= substr($format, ++$i, 1);
            continue;
        }
        switch ($sub) {
            case'Y': $out .= $j_y; break;
            case'm': $out .= sprintf('%02d', $j_m); break;
            case'd': $out .= sprintf('%02d', $j_d); break;
            case'H': $out .= $date[0]; break;
            case'i': $out .= $date[1]; break;
            case's': $out .= $date[2]; break;
            case'w': $out .= ($date[6] == 6) ? 0 : $date[6] + 1; break;
            default: $out .= $sub;
        }
    }
    return ($tr_num != 'en') ? tr_num($out, 'fa', '.') : $out;
}

function gregorian_to_jalali($g_y, $g_m, $g_d) {
    $g_days_in_month = array(31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
    $j_days_in_month = array(31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29);
    $gy = $g_y - 1600;
    $gm = $g_m - 1;
    $gd = $g_d - 1;
    $g_day_no = 365 * $gy + div($gy + 3, 4) - div($gy + 99, 100) + div($gy + 399, 400);
    for ($i = 0; $i < $gm; ++$i)
        $g_day_no += $g_days_in_month[$i];
    if ($gm > 1 && (($gy % 4 == 0 && $gy % 100 != 0) || ($gy % 400 == 0)))
        $g_day_no++;
    $g_day_no += $gd;
    $j_day_no = $g_day_no - 79;
    $j_np = div($j_day_no, 12053);
    $j_day_no = $j_day_no % 12053;
    $jy = 979 + 33 * $j_np + 4 * div($j_day_no, 1461);
    $j_day_no %= 1461;
    if ($j_day_no >= 366) {
        $jy += div($j_day_no - 1, 365);
        $j_day_no = ($j_day_no - 1) % 365;
    }
    for ($i = 0; $i < 11 && $j_day_no >= $j_days_in_month[$i]; ++$i)
        $j_day_no -= $j_days_in_month[$i];
    $jm = $i + 1;
    $jd = $j_day_no + 1;
    return array($jy, $jm, $jd);
}

function div($a, $b) {
    return (int) ($a / $b);
}

function tr_num($str, $mod = 'en', $mf = '٫') {
    $num_a = array('0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '.');
    $key_a = array('۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', $mf);
    return ($mod == 'fa') ? str_replace($num_a, $key_a, $str) : str_replace($key_a, $num_a, $str);
}

function jmktime($h = '', $m = '', $s = '', $jm = '', $jd = '', $jy = '') {
    if ($h === '') {
        list($h, $m, $s, $jm, $jd, $jy) = explode('_', jdate('H_i_s_m_d_Y'));
    } else {
        $h = tr_num($h);
        $m = tr_num($m);
        $s = tr_num($s);
        $jm = tr_num($jm);
        $jd = tr_num($jd);
        $jy = tr_num($jy);
    }
    list($gy, $gm, $gd) = jalali_to_gregorian($jy, $jm, $jd);
    return mktime($h, $m, $s, $gm, $gd, $gy);
}

function jalali_to_gregorian($j_y, $j_m, $j_d) {
    $g_days_in_month = array(31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
    $j_days_in_month = array(31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29);
    $jy = $j_y - 979;
    $jm = $j_m - 1;
    $jd = $j_d - 1;
    $j_day_no = 365 * $jy + div($jy, 33) * 8 + div($jy % 33 + 3, 4);
    for ($i = 0; $i < $jm; ++$i)
        $j_day_no += $j_days_in_month[$i];
    $j_day_no += $jd;
    $g_day_no = $j_day_no + 79;
    $gy = 1600 + 400 * div($g_day_no, 146097);
    $g_day_no = $g_day_no % 146097;
    $leap = true;
    if ($g_day_no >= 36525) {
        $g_day_no--;
        $gy += 100 * div($g_day_no, 36524);
        $g_day_no = $g_day_no % 36524;
        if ($g_day_no >= 365)
            $g_day_no++;
        $leap = false;
    }
    $gy += 4 * div($g_day_no, 1461);
    $g_day_no %= 1461;
    if ($g_day_no >= 366) {
        $leap = false;
        $g_day_no--;
        $gy += div($g_day_no, 365);
        $g_day_no = $g_day_no % 365;
    }
    for ($i = 0; $g_day_no >= $g_days_in_month[$i] + ($i == 1 && $leap); $i++)
        $g_day_no -= $g_days_in_month[$i] + ($i == 1 && $leap);
    $gm = $i + 1;
    $gd = $g_day_no + 1;
    return array($gy, $gm, $gd);
}
?>