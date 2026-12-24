<?php
header('Content-Type: application/json');
require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

$categorie_id = $_GET['categorie_id'] ?? 0;

if($categorie_id) {
    $query = "SELECT * FROM Type WHERE id_categorie = :categorie_id ORDER BY nom_type";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':categorie_id', $categorie_id);
    $stmt->execute();
    echo json_encode($stmt->fetchAll());
} else {
    echo json_encode([]);
}
?>