<?php

class DataBaseConnection {

    private static mixed $conn = null;

    public static function getConnection(): mysqli {

        if (self::$conn === null) {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            self::$conn = new mysqli(
                getenv("DB_HOST") ?: "",
                getenv("DB_USER") ?: "",
                getenv("DB_PASSWORD") ?: "",
                getenv("DB_NAME") ?: ""
            );
            self::$conn->set_charset("utf8mb4");
        }
        
        return self::$conn;
    }

}

?>
