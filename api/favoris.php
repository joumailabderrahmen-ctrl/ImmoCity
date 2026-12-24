<?php
// Activer les logs d'erreur mais pas l'affichage
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', '/tmp/php_errors.log');

// Buffer de sortie pour capturer les éventuels échos parasites
ob_start();

header('Content-Type: application/json; charset=UTF-8');

// Chemin absolu pour éviter les problèmes de chemin
define('ROOT_PATH', dirname(__DIR__));

// Inclure les fichiers avec chemin absolu
$config_path = ROOT_PATH . '/config/database.php';
if (!file_exists($config_path)) {
    echo json_encode(['success' => false, 'message' => 'Fichier de configuration introuvable: ' . $config_path]);
    exit();
}

require_once $config_path;

// Démarrer la session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Non connecté']);
    exit();
}

$response = []; // Initialiser la variable

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Vérifier la connexion
    if (!$db) {
        throw new Exception('Impossible de se connecter à la base de données');
    }
    
    // Lire les données POST
    $input = file_get_contents('php://input');
    
    if (empty($input)) {
        echo json_encode(['success' => false, 'message' => 'Aucune donnée reçue']);
        exit();
    }
    
    $data = json_decode($input, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        echo json_encode(['success' => false, 'message' => 'JSON invalide: ' . json_last_error_msg()]);
        exit();
    }
    
    // Validation
    $bien_id = isset($data['bien_id']) ? (int)$data['bien_id'] : 0;
    $action = $data['action'] ?? 'toggle';
    
    if ($bien_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'ID de bien invalide']);
        exit();
    }
    
    $user_id = $_SESSION['user_id'];
    
    // Log pour debug
    error_log("Favoris: user_id=$user_id, bien_id=$bien_id, action=$action");
    
    // TOGGLE ou actions spécifiques
    if ($action === 'toggle') {
        // Vérifier si déjà en favori
        $check_sql = "SELECT id_favori FROM Favoris WHERE id_utilisateur = ? AND id_bien = ?";
        $check_stmt = $db->prepare($check_sql);
        if (!$check_stmt->execute([$user_id, $bien_id])) {
            $error_info = $check_stmt->errorInfo();
            throw new Exception('Erreur SQL (check): ' . $error_info[2]);
        }
        
        if ($check_stmt->rowCount() > 0) {
            // Supprimer
            $delete_sql = "DELETE FROM Favoris WHERE id_utilisateur = ? AND id_bien = ?";
            $delete_stmt = $db->prepare($delete_sql);
            
            if ($delete_stmt->execute([$user_id, $bien_id])) {
                $response = [
                    'success' => true,
                    'message' => 'Retiré des favoris',
                    'action' => 'removed'
                ];
            } else {
                $error_info = $delete_stmt->errorInfo();
                throw new Exception('Erreur lors de la suppression: ' . $error_info[2]);
            }
        } else {
            // Vérifier que le bien existe
            $verify_sql = "SELECT id_bien FROM Bien WHERE id_bien = ?";
            $verify_stmt = $db->prepare($verify_sql);
            if (!$verify_stmt->execute([$bien_id])) {
                $error_info = $verify_stmt->errorInfo();
                throw new Exception('Erreur SQL (verify): ' . $error_info[2]);
            }
            
            if ($verify_stmt->rowCount() == 0) {
                echo json_encode(['success' => false, 'message' => 'Bien non trouvé']);
                exit();
            }
            
            // Ajouter
            $insert_sql = "INSERT INTO Favoris (id_utilisateur, id_bien, date_ajout) VALUES (?, ?, NOW())";
            $insert_stmt = $db->prepare($insert_sql);
            
            if ($insert_stmt->execute([$user_id, $bien_id])) {
                $response = [
                    'success' => true,
                    'message' => 'Ajouté aux favoris',
                    'action' => 'added'
                ];
            } else {
                $error_info = $insert_stmt->errorInfo();
                throw new Exception('Erreur SQL (insert): ' . $error_info[2]);
            }
        }
    } elseif ($action === 'add') {
        // Ajouter explicitement (uniquement si pas déjà présent)
        // ... (code similaire à la section d'ajout ci-dessus)
    } elseif ($action === 'remove') {
        // Supprimer explicitement
        // ... (code similaire à la section de suppression ci-dessus)
    } else {
        echo json_encode(['success' => false, 'message' => 'Action non reconnue']);
        exit();
    }
    
    // Nettoyer tout écho parasite
    ob_end_clean();
    
    // Vérifier que la réponse est définie
    if (empty($response)) {
        $response = ['success' => false, 'message' => 'Action non traitée'];
    }
    
    // Envoyer la réponse
    echo json_encode($response);
    
} catch (Exception $e) {
    // Nettoyer la sortie
    if (ob_get_length()) {
        ob_end_clean();
    }
    
    // Log de l'erreur
    error_log("Exception dans favoris.php: " . $e->getMessage());
    
    // Envoyer une réponse d'erreur
    echo json_encode([
        'success' => false,
        'message' => 'Erreur: ' . $e->getMessage()
    ]);
}

exit();
?>