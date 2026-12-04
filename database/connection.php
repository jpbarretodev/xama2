<?php

class DataBaseConnection {

    private static mixed $conn = null;

    // ALTERAÇÃO: lê credenciais por ambiente; mantém valores locais padrão para XAMPP.
    public static function getConnection(): mysqli {

        if (self::$conn === null) {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            self::$conn = new mysqli(
                getenv("DB_HOST") ?: "localhost",
                getenv("DB_USER") ?: "root",
                getenv("DB_PASSWORD") ?: "",
                getenv("DB_NAME") ?: "testecartorio"
            );
            self::$conn->set_charset("utf8mb4");
        }
        
        return self::$conn;
    }

}

?>
