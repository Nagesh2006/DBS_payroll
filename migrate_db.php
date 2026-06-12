<?php
require 'config/db_connect.php';

function execute_sql($conn, $sql, $msg) {
    echo "Executing: $msg... ";
    $stmt = oci_parse($conn, $sql);
    if (@oci_execute($stmt)) {
        echo "SUCCESS\n";
    } else {
        $e = oci_error($stmt);
        echo "FAILED: " . ($e['message'] ?? 'Unknown Error') . "\n";
    }
}

// 1. Prepare PAYSLIP_LOG - add emp_id and pay_month
execute_sql($conn, "ALTER TABLE PAYSLIP_LOG ADD (EMP_ID NUMBER, PAY_MONTH DATE)", "Adding columns to PAYSLIP_LOG");

// Update PAYSLIP_LOG with data from PAYROLL
$update_log = "UPDATE PAYSLIP_LOG pl 
               SET (EMP_ID, PAY_MONTH) = (SELECT p.EMP_ID, p.PAY_MONTH FROM PAYROLL p WHERE p.PAY_ID = pl.PAY_ID)
               WHERE pl.PAY_ID IS NOT NULL";
execute_sql($conn, $update_log, "Migrating data in PAYSLIP_LOG");

// 2. Clear duplicates in tables before PK changes (keeping only the latest/max record)
// SALARY_STRUCTURE
execute_sql($conn, "DELETE FROM SALARY_STRUCTURE WHERE SAL_ID NOT IN (SELECT MAX(SAL_ID) FROM SALARY_STRUCTURE GROUP BY EMP_ID)", "Removing duplicate salary structures (if any)");

// PAYROLL
execute_sql($conn, "DELETE FROM PAYROLL WHERE PAY_ID NOT IN (SELECT MAX(PAY_ID) FROM PAYROLL GROUP BY EMP_ID, TRUNC(PAY_MONTH, 'MM'))", "Removing duplicate payroll records");

// ATTENDANCE
execute_sql($conn, "DELETE FROM ATTENDANCE WHERE ATT_ID NOT IN (SELECT MAX(ATT_ID) FROM ATTENDANCE GROUP BY EMP_ID, TRUNC(ATT_MONTH, 'MM'))", "Removing duplicate attendance records");

// DAILY_ATTENDANCE
execute_sql($conn, "DELETE FROM DAILY_ATTENDANCE WHERE DA_ID NOT IN (SELECT MAX(DA_ID) FROM DAILY_ATTENDANCE GROUP BY EMP_ID, TRUNC(ATT_DATE))", "Removing duplicate daily attendance");


// 3. Drop Primary Keys and Surrogate ID columns
// PAYSLIP_LOG
execute_sql($conn, "ALTER TABLE PAYSLIP_LOG DROP COLUMN PAY_ID", "Dropping PAY_ID from PAYSLIP_LOG");

// PAYROLL
execute_sql($conn, "ALTER TABLE PAYROLL DROP PRIMARY KEY", "Dropping PK from PAYROLL");
execute_sql($conn, "ALTER TABLE PAYROLL DROP COLUMN PAY_ID", "Dropping PAY_ID column");
execute_sql($conn, "ALTER TABLE PAYROLL DROP COLUMN SAL_ID", "Dropping SAL_ID column");

// SALARY_STRUCTURE
execute_sql($conn, "ALTER TABLE SALARY_STRUCTURE DROP PRIMARY KEY", "Dropping PK from SALARY_STRUCTURE");
execute_sql($conn, "ALTER TABLE SALARY_STRUCTURE DROP COLUMN SAL_ID", "Dropping SAL_ID column");

// ATTENDANCE
execute_sql($conn, "ALTER TABLE ATTENDANCE DROP PRIMARY KEY", "Dropping PK from ATTENDANCE");
execute_sql($conn, "ALTER TABLE ATTENDANCE DROP COLUMN ATT_ID", "Dropping ATT_ID column");

// DAILY_ATTENDANCE
execute_sql($conn, "ALTER TABLE DAILY_ATTENDANCE DROP PRIMARY KEY", "Dropping PK from DAILY_ATTENDANCE");
execute_sql($conn, "ALTER TABLE DAILY_ATTENDANCE DROP COLUMN DA_ID", "Dropping DA_ID column");


// 4. Set New Primary Keys and Constraints
execute_sql($conn, "ALTER TABLE SALARY_STRUCTURE ADD CONSTRAINT PK_SALARY_STRUCTURE PRIMARY KEY (EMP_ID)", "Setting PK for SALARY_STRUCTURE");
execute_sql($conn, "ALTER TABLE PAYROLL ADD CONSTRAINT PK_PAYROLL PRIMARY KEY (EMP_ID, PAY_MONTH)", "Setting PK for PAYROLL");
execute_sql($conn, "ALTER TABLE ATTENDANCE ADD CONSTRAINT PK_ATTENDANCE PRIMARY KEY (EMP_ID, ATT_MONTH)", "Setting PK for ATTENDANCE");
execute_sql($conn, "ALTER TABLE DAILY_ATTENDANCE ADD CONSTRAINT PK_DAILY_ATTENDANCE PRIMARY KEY (EMP_ID, ATT_DATE)", "Setting PK for DAILY_ATTENDANCE");

// 5. Add Foreign Key constraints for realism
execute_sql($conn, "ALTER TABLE SALARY_STRUCTURE ADD CONSTRAINT FK_SALSTR_EMP FOREIGN KEY (EMP_ID) REFERENCES EMPLOYEE(EMP_ID) ON DELETE CASCADE", "Adding FK to SALARY_STRUCTURE");
execute_sql($conn, "ALTER TABLE PAYROLL ADD CONSTRAINT FK_PAYROLL_EMP FOREIGN KEY (EMP_ID) REFERENCES EMPLOYEE(EMP_ID) ON DELETE CASCADE", "Adding FK to PAYROLL");
execute_sql($conn, "ALTER TABLE ATTENDANCE ADD CONSTRAINT FK_ATTENDANCE_EMP FOREIGN KEY (EMP_ID) REFERENCES EMPLOYEE(EMP_ID) ON DELETE CASCADE", "Adding FK to ATTENDANCE");
execute_sql($conn, "ALTER TABLE DAILY_ATTENDANCE ADD CONSTRAINT FK_DAILY_ATT_EMP FOREIGN KEY (EMP_ID) REFERENCES EMPLOYEE(EMP_ID) ON DELETE CASCADE", "Adding FK to DAILY_ATTENDANCE");
execute_sql($conn, "ALTER TABLE PAYSLIP_LOG ADD CONSTRAINT FK_PAYSLIP_EMP FOREIGN KEY (EMP_ID) REFERENCES EMPLOYEE(EMP_ID) ON DELETE CASCADE", "Adding FK to PAYSLIP_LOG");

// 6. Not Null and Check constraints
execute_sql($conn, "ALTER TABLE SALARY_STRUCTURE MODIFY (BASIC_SALARY NOT NULL)", "Setting BASIC_SALARY NOT NULL");
execute_sql($conn, "ALTER TABLE PAYROLL MODIFY (NET_PAY NOT NULL)", "Setting NET_PAY NOT NULL");
execute_sql($conn, "ALTER TABLE ATTENDANCE MODIFY (DAYS_PRESENT DEFAULT 0 NOT NULL)", "Setting DAYS_PRESENT Not Null and Default");

echo "\nMigration script finished.\n";
?>
