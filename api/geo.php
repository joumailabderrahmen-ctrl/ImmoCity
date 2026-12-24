<?php
header('Content-Type: application/json');
require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

$action = $_GET['action'] ?? '';

switch($action) {
    case 'provinces':
        $region_id = $_GET['region_id'] ?? 0;
        $query = "SELECT * FROM Province WHERE id_region = :region_id ORDER BY nom_province";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':region_id', $region_id);
        $stmt->execute();
        echo json_encode($stmt->fetchAll());
        break;
        
    case 'communes':
        $province_id = $_GET['province_id'] ?? 0;
        $query = "SELECT * FROM Commune WHERE id_province = :province_id ORDER BY nom_commune";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':province_id', $province_id);
        $stmt->execute();
        echo json_encode($stmt->fetchAll());
        break;
        
    case 'quartiers':
        $commune_id = $_GET['commune_id'] ?? 0;
        $query = "SELECT * FROM Quartier WHERE id_commune = :commune_id ORDER BY nom_quartier";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':commune_id', $commune_id);
        $stmt->execute();
        echo json_encode($stmt->fetchAll());
        break;
        
    default:
        echo json_encode(['error' => 'Action invalide']);
}
?>