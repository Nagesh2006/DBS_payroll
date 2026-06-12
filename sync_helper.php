<?php
/**
 * Helper function to sync daily tracking to monthly ATTENDANCE table
 * @param resource $conn Oracle connection resource
 * @param string $sync_month The month to sync (e.g. '2026-03-01' or '2026-03-30' - it extracts the month)
 * @param int|null $specific_emp_id Optionally restrict to a specific employee
 * @return int Number of records synced
 */
function sync_daily_to_monthly($conn, $sync_month, $specific_emp_id = null) {
    if (strlen($sync_month) === 7) {
        $sync_month .= '-01';
    }
    if ($specific_emp_id) {
        $sync_sql = "
            SELECT emp_id,
                SUM(CASE WHEN ATT_STATUS IN ('Present', 'Half Day') THEN 1 ELSE 0 END) as p_days,
                SUM(CASE WHEN ATT_STATUS IN ('Absent', 'Leave') THEN 1 ELSE 0 END) as a_days
            FROM DAILY_ATTENDANCE
            WHERE TRUNC(att_date, 'MM') = TRUNC(TO_DATE(:sync_month, 'YYYY-MM-DD'), 'MM')
              AND emp_id = :emp_id
            GROUP BY emp_id
        ";
        $sync_stmt = oci_parse($conn, $sync_sql);
        oci_bind_by_name($sync_stmt, ':sync_month', $sync_month);
        oci_bind_by_name($sync_stmt, ':emp_id', $specific_emp_id);
    } else {
        $sync_sql = "
            SELECT emp_id,
                SUM(CASE WHEN ATT_STATUS IN ('Present', 'Half Day') THEN 1 ELSE 0 END) as p_days,
                SUM(CASE WHEN ATT_STATUS IN ('Absent', 'Leave') THEN 1 ELSE 0 END) as a_days
            FROM DAILY_ATTENDANCE
            WHERE TRUNC(att_date, 'MM') = TRUNC(TO_DATE(:sync_month, 'YYYY-MM-DD'), 'MM')
            GROUP BY emp_id
        ";
        $sync_stmt = oci_parse($conn, $sync_sql);
        oci_bind_by_name($sync_stmt, ':sync_month', $sync_month);
    }
    
    oci_execute($sync_stmt);
    
    $synced_count = 0;
    while ($row = oci_fetch_assoc($sync_stmt)) {
        $emp_id = $row['EMP_ID'];
        $p_days = (int)$row['P_DAYS'];
        $a_days = (int)$row['A_DAYS'];
        
        $check = oci_parse($conn, "SELECT COUNT(*) AS cnt FROM ATTENDANCE 
                  WHERE emp_id = :emp_id 
                  AND TRUNC(att_month,'MM') = TRUNC(TO_DATE(:sync_month,'YYYY-MM-DD'),'MM')");
        oci_bind_by_name($check, ':emp_id', $emp_id);
        oci_bind_by_name($check, ':sync_month', $sync_month);
        oci_execute($check);
        $check_row = oci_fetch_assoc($check);
        
        if ($check_row['CNT'] > 0) {
            $up_stmt = oci_parse($conn, "UPDATE ATTENDANCE SET days_present = :p_days, days_absent = :a_days 
                        WHERE emp_id = :emp_id 
                        AND TRUNC(att_month,'MM') = TRUNC(TO_DATE(:sync_month,'YYYY-MM-DD'),'MM')");
            oci_bind_by_name($up_stmt, ':p_days', $p_days);
            oci_bind_by_name($up_stmt, ':a_days', $a_days);
            oci_bind_by_name($up_stmt, ':emp_id', $emp_id);
            oci_bind_by_name($up_stmt, ':sync_month', $sync_month);
            oci_execute($up_stmt);
        } else {
            $in_stmt = oci_parse($conn, "INSERT INTO ATTENDANCE (emp_id, att_month, days_present, days_absent, overtime_hrs) 
                           VALUES (:emp_id, TO_DATE(:sync_month,'YYYY-MM-DD'), :p_days, :a_days, 0)");
            oci_bind_by_name($in_stmt, ':emp_id', $emp_id);
            oci_bind_by_name($in_stmt, ':sync_month', $sync_month);
            oci_bind_by_name($in_stmt, ':p_days', $p_days);
            oci_bind_by_name($in_stmt, ':a_days', $a_days);
            oci_execute($in_stmt);
        }
        $synced_count++;
    }
    return $synced_count;
}
?>
