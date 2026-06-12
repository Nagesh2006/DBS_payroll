$files = Get-ChildItem -Path "c:\xampp\htdocs\payroll_system" -Recurse -Include *.php | Where-Object { $_.Name -ne "daily_attendance.php" }

foreach ($file in $files) {
    try {
        $content = Get-Content $file.FullName -Raw -Encoding UTF8
        $newContent = $content
        
        # Match 'attendance.php'
        if ($content -match '(<li><a href="attendance\.php".*?><span class="menu-icon">📅</span> Attendance</a></li>)') {
            $newContent = $content -replace '(<li><a href="attendance\.php".*?><span class="menu-icon">📅</span> Attendance</a></li>)', "`$1`n            <li><a href=`"daily_attendance.php`"><span class=`"menu-icon`">📝</span> Daily Track</a></li>"
        }
        # Match '../modules/attendance.php'
        elseif ($content -match '(<li><a href="\.\./modules/attendance\.php".*?><span class="menu-icon">📅</span> Attendance</a></li>)') {
            $newContent = $content -replace '(<li><a href="\.\./modules/attendance\.php".*?><span class="menu-icon">📅</span> Attendance</a></li>)', "`$1`n            <li><a href=`"../modules/daily_attendance.php`"><span class=`"menu-icon`">📝</span> Daily Track</a></li>"
        }
        # Match 'modules/attendance.php'
        elseif ($content -match '(<li><a href="modules/attendance\.php".*?><span class="menu-icon">📅</span> Attendance</a></li>)') {
            $newContent = $content -replace '(<li><a href="modules/attendance\.php".*?><span class="menu-icon">📅</span> Attendance</a></li>)', "`$1`n            <li><a href=`"modules/daily_attendance.php`"><span class=`"menu-icon`">📝</span> Daily Track</a></li>"
        }

        if ($newContent -cne $content) {
            Write-Host "Updated sidebars in: $($file.Name)"
            Set-Content -Path $file.FullName -Value $newContent -Encoding UTF8
        }
    } catch {
        Write-Host "Error processing file: $($file.FullName) - $_"
    }
}
