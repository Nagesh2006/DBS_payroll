<?php
$dir = new RecursiveDirectoryIterator(__DIR__);
$ite = new RecursiveIteratorIterator($dir);
$files = new RegexIterator($ite, '/^.+\.php$/i', RecursiveRegexIterator::GET_MATCH);

foreach($files as $file) {
    if (basename($file[0]) == 'daily_attendance.php' || basename($file[0]) == 'update_sidebar.php') continue;
    
    $content = file_get_contents($file[0]);
    $newContent = $content;
    
    // Pattern 1: attendance.php
    $newContent = preg_replace(
        '/(<li><a href="attendance\.php".*?><span class="menu-icon">📅<\/span> Attendance<\/a><\/li>)/',
        "$1\n            <li><a href=\"daily_attendance.php\"><span class=\"menu-icon\">📝</span> Daily Track</a></li>",
        $newContent
    );
    // Pattern 2: ../modules/attendance.php
    $newContent = preg_replace(
        '/(<li><a href="\.\.\/modules\/attendance\.php".*?><span class="menu-icon">📅<\/span> Attendance<\/a><\/li>)/',
        "$1\n            <li><a href=\"../modules/daily_attendance.php\"><span class=\"menu-icon\">📝</span> Daily Track</a></li>",
        $newContent
    );
    // Pattern 3: modules/attendance.php
    $newContent = preg_replace(
        '/(<li><a href="modules\/attendance\.php".*?><span class="menu-icon">📅<\/span> Attendance<\/a><\/li>)/',
        "$1\n            <li><a href=\"modules/daily_attendance.php\"><span class=\"menu-icon\">📝</span> Daily Track</a></li>",
        $newContent
    );

    if ($newContent !== $content) {
        file_put_contents($file[0], $newContent);
        echo "Updated: " . $file[0] . "\n";
    }
}
?>
