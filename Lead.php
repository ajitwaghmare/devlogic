<?php
 
class Lead {
 
    public static function getAll($conn) {
        $result = $conn->query("SELECT * FROM leads");
        return $result;
    }
 
}
 
?>