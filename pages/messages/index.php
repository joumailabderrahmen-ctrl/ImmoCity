<?php
$page_title = "Messagerie";
require_once '../../includes/header.php';

if(!isLoggedIn()) {
    setFlash('danger', 'Vous devez être connecté');
    redirect('/pages/auth/login.php');
}

$database = new Database();
$db = $database->getConnection();
$user_id = $_SESSION['user_id'];

// Traitement envoi de message
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_message'])) {
    $destinataire_id = $_POST['destinataire_id'];
    $bien_id = $_POST['bien_id'] ?: null;
    $objet = trim($_POST['objet']);
    $contenu = trim($_POST['contenu']);
    
    if(!empty($contenu)) {
        $insert_query = "INSERT INTO Message (id_expediteur, id_destinataire, id_bien, objet, contenu)
                        VALUES (:exp, :dest, :bien, :objet, :contenu)";
        $stmt = $db->prepare($insert_query);
        $stmt->bindParam(':exp', $user_id);
        $stmt->bindParam(':dest', $destinataire_id);
        $stmt->bindParam(':bien', $bien_id);
        $stmt->bindParam(':objet', $objet);
        $stmt->bindParam(':contenu', $contenu);
        
        if($stmt->execute()) {
            setFlash('success', 'Message envoyé avec succès');
        }
    }
}

// Marquer comme lu
if(isset($_GET['view'])) {
    $message_id = $_GET['view'];
    $update_query = "UPDATE Message SET lu = 1 WHERE id_message = :msg_id AND id_destinataire = :user_id";
    $stmt_update = $db->prepare($update_query);
    $stmt_update->bindParam(':msg_id', $message_id);
    $stmt_update->bindParam(':user_id', $user_id);
    $stmt_update->execute();
}

// SIMPLIFICATION : Récupérer les conversations (version corrigée)
$conversations_query = "
SELECT DISTINCT
    CASE 
        WHEN m.id_expediteur = :user_id THEN m.id_destinataire
        ELSE m.id_expediteur
    END as interlocuteur_id,
    u.prenom, 
    u.nom, 
    u.photo_profil,
    u.role,
    MAX(m.date_envoi) as derniere_date,
    (
        SELECT m2.contenu 
        FROM Message m2
        WHERE (m2.id_expediteur = :user_id2 AND m2.id_destinataire = interlocuteur_id)
           OR (m2.id_expediteur = interlocuteur_id AND m2.id_destinataire = :user_id3)
        ORDER BY m2.date_envoi DESC 
        LIMIT 1
    ) as dernier_message,
    (
        SELECT COUNT(*) 
        FROM Message m3 
        WHERE m3.id_destinataire = :user_id4 
          AND m3.lu = 0 
          AND m3.id_expediteur = interlocuteur_id
    ) as non_lus
FROM Message m
INNER JOIN Utilisateur u ON (
    (m.id_expediteur = :user_id5 AND u.id_utilisateur = m.id_destinataire)
    OR 
    (m.id_destinataire = :user_id6 AND u.id_utilisateur = m.id_expediteur)
)
WHERE (m.id_expediteur = :user_id7 OR m.id_destinataire = :user_id8)
GROUP BY interlocuteur_id, u.prenom, u.nom, u.photo_profil, u.role
ORDER BY derniere_date DESC";

$stmt_conv = $db->prepare($conversations_query);

// Liaison des paramètres (chaque :user_id doit être lié séparément)
$stmt_conv->bindParam(':user_id', $user_id);
$stmt_conv->bindParam(':user_id2', $user_id);
$stmt_conv->bindParam(':user_id3', $user_id);
$stmt_conv->bindParam(':user_id4', $user_id);
$stmt_conv->bindParam(':user_id5', $user_id);
$stmt_conv->bindParam(':user_id6', $user_id);
$stmt_conv->bindParam(':user_id7', $user_id);
$stmt_conv->bindParam(':user_id8', $user_id);

$stmt_conv->execute();
$conversations = $stmt_conv->fetchAll();

// ALTERNATIVE PLUS SIMPLE (si la version ci-dessus est trop complexe) :
// Version simplifiée pour déboguer
/*
$conversations_query_simple = "
SELECT DISTINCT
    u.id_utilisateur as interlocuteur_id,
    u.prenom, 
    u.nom, 
    u.photo_profil,
    u.role,
    MAX(m.date_envoi) as derniere_date
FROM Message m
INNER JOIN Utilisateur u ON (
    (m.id_expediteur = :user_id AND u.id_utilisateur = m.id_destinataire)
    OR 
    (m.id_destinataire = :user_id2 AND u.id_utilisateur = m.id_expediteur)
)
WHERE (m.id_expediteur = :user_id3 OR m.id_destinataire = :user_id4)
GROUP BY u.id_utilisateur, u.prenom, u.nom, u.photo_profil, u.role
ORDER BY derniere_date DESC";

$stmt_conv_simple = $db->prepare($conversations_query_simple);
$stmt_conv_simple->bindParam(':user_id', $user_id);
$stmt_conv_simple->bindParam(':user_id2', $user_id);
$stmt_conv_simple->bindParam(':user_id3', $user_id);
$stmt_conv_simple->bindParam(':user_id4', $user_id);
$stmt_conv_simple->execute();
$conversations = $stmt_conv_simple->fetchAll();
*/

// Conversation sélectionnée
$selected_conversation = $_GET['contact'] ?? ($conversations[0]['interlocuteur_id'] ?? null);

// Récupérer les messages de la conversation
$messages = [];
if($selected_conversation) {
    $messages_query = "SELECT m.*, u.prenom, u.nom, b.titre as bien_titre
                      FROM Message m
                      JOIN Utilisateur u ON m.id_expediteur = u.id_utilisateur
                      LEFT JOIN Bien b ON m.id_bien = b.id_bien
                      WHERE (m.id_expediteur = :user_id AND m.id_destinataire = :contact_id)
                         OR (m.id_expediteur = :contact_id AND m.id_destinataire = :user_id2)
                      ORDER BY m.date_envoi ASC";
    
    $stmt_msg = $db->prepare($messages_query);
    $stmt_msg->bindParam(':user_id', $user_id);
    $stmt_msg->bindParam(':user_id2', $user_id);
    $stmt_msg->bindParam(':contact_id', $selected_conversation);
    $stmt_msg->execute();
    $messages = $stmt_msg->fetchAll();
    
    // Info du contact
    $contact_query = "SELECT * FROM Utilisateur WHERE id_utilisateur = :contact_id";
    $stmt_contact = $db->prepare($contact_query);
    $stmt_contact->bindParam(':contact_id', $selected_conversation);
    $stmt_contact->execute();
    $contact_info = $stmt_contact->fetch();
}

// Bien référencé (pour nouveau message)
$bien_id = $_GET['bien'] ?? null;
$bien_info = null;
if($bien_id) {
    $bien_query = "SELECT b.*, u.id_utilisateur as proprio_id, u.prenom, u.nom 
                   FROM Bien b
                   JOIN Utilisateur u ON b.id_utilisateur = u.id_utilisateur
                   WHERE b.id_bien = :bien_id";
    $stmt_bien = $db->prepare($bien_query);
    $stmt_bien->bindParam(':bien_id', $bien_id);
    $stmt_bien->execute();
    $bien_info = $stmt_bien->fetch();
    
    if($bien_info && !$selected_conversation) {
        $selected_conversation = $bien_info['proprio_id'];
    }
}
?>

<div class="container" style="margin-top: 2rem; margin-bottom: 4rem;">
    <!-- Le reste du HTML reste inchangé -->
    <h1 style="margin-bottom: 2rem;">
        <i class="fas fa-envelope"></i> Messagerie
    </h1>
    
    <div style="display: grid; grid-template-columns: 350px 1fr; gap: 2rem; height: 600px;">
        <!-- Liste des Conversations -->
        <div style="background: white; border-radius: 12px; box-shadow: var(--shadow); overflow: hidden; display: flex; flex-direction: column;">
            <div style="padding: 1.5rem; border-bottom: 1px solid var(--border-color);">
                <h3 style="color: var(--primary-color);">
                    <i class="fas fa-comments"></i> Conversations
                </h3>
            </div>
            
            <div style="flex: 1; overflow-y: auto;">
                <?php if(count($conversations) > 0): ?>
                    <?php foreach($conversations as $conv): ?>
                        <a href="?contact=<?php echo $conv['interlocuteur_id']; ?>"
                           style="display: block; padding: 1rem; border-bottom: 1px solid var(--border-color); 
                                  background: <?php echo $conv['interlocuteur_id'] == $selected_conversation ? 'var(--bg-light)' : 'white'; ?>;
                                  transition: var(--transition);"
                           onmouseover="this.style.background='var(--bg-light)'"
                           onmouseout="this.style.background='<?php echo $conv['interlocuteur_id'] == $selected_conversation ? 'var(--bg-light)' : 'white'; ?>'">
                            <div style="display: flex; gap: 1rem; align-items: start;">
                                <div style="width: 50px; height: 50px; border-radius: 50%; background: var(--primary-color); 
                                            color: white; display: flex; align-items: center; justify-content: center; 
                                            font-weight: bold; flex-shrink: 0;">
                                    <?php echo getInitials($conv['nom'], $conv['prenom']); ?>
                                </div>
                                <div style="flex: 1; min-width: 0;">
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.25rem;">
                                        <strong style="color: var(--text-dark);">
                                            <?php echo e($conv['prenom'] . ' ' . $conv['nom']); ?>
                                        </strong>
                                        <?php if(isset($conv['non_lus']) && $conv['non_lus'] > 0): ?>
                                            <span style="background: var(--danger); color: white; 
                                                         padding: 0.125rem 0.5rem; border-radius: 10px; 
                                                         font-size: 0.75rem;">
                                                <?php echo $conv['non_lus']; ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <p style="color: var(--text-light); font-size: 0.9rem; 
                                              overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                        <?php echo isset($conv['dernier_message']) ? e(substr($conv['dernier_message'], 0, 50)) . '...' : 'Aucun message'; ?>
                                    </p>
                                    <p style="color: var(--text-light); font-size: 0.8rem;">
                                        <?php echo isset($conv['derniere_date']) ? timeAgo($conv['derniere_date']) : ''; ?>
                                    </p>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="padding: 3rem; text-align: center; color: var(--text-light);">
                        <i class="fas fa-inbox" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.3;"></i>
                        <p>Aucune conversation</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Zone de Conversation -->
        <div style="background: white; border-radius: 12px; box-shadow: var(--shadow); display: flex; flex-direction: column; overflow: hidden;">
            <?php if($selected_conversation && isset($contact_info)): ?>
                <!-- En-tête Conversation -->
                <div style="padding: 1.5rem; border-bottom: 1px solid var(--border-color); background: var(--bg-light);">
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <div style="width: 50px; height: 50px; border-radius: 50%; background: var(--primary-color); 
                                    color: white; display: flex; align-items: center; justify-content: center; 
                                    font-weight: bold;">
                            <?php echo getInitials($contact_info['nom'], $contact_info['prenom']); ?>
                        </div>
                        <div>
                            <h3 style="color: var(--text-dark);">
                                <?php echo e($contact_info['prenom'] . ' ' . $contact_info['nom']); ?>
                            </h3>
                            <p style="color: var(--text-light); font-size: 0.9rem;">
                                <?php echo ucfirst($contact_info['role']); ?>
                            </p>
                        </div>
                    </div>
                </div>
                
                <!-- Messages -->
                <div id="messagesContainer" style="flex: 1; overflow-y: auto; padding: 1.5rem;">
                    <?php foreach($messages as $msg): ?>
                        <div style="margin-bottom: 1.5rem; display: flex; 
                                    justify-content: <?php echo $msg['id_expediteur'] == $user_id ? 'flex-end' : 'flex-start'; ?>;">
                            <div style="max-width: 70%; 
                                        background: <?php echo $msg['id_expediteur'] == $user_id ? 'var(--primary-color)' : 'var(--bg-light)'; ?>; 
                                        color: <?php echo $msg['id_expediteur'] == $user_id ? 'white' : 'var(--text-dark)'; ?>; 
                                        padding: 1rem; border-radius: 12px;
                                        border-bottom-<?php echo $msg['id_expediteur'] == $user_id ? 'right' : 'left'; ?>-radius: 0;">
                                <?php if($msg['objet']): ?>
                                    <strong style="display: block; margin-bottom: 0.5rem;">
                                        <?php echo e($msg['objet']); ?>
                                    </strong>
                                <?php endif; ?>
                                
                                <?php if($msg['bien_titre']): ?>
                                    <div style="padding: 0.5rem; margin-bottom: 0.5rem; border-radius: 8px;
                                                background: <?php echo $msg['id_expediteur'] == $user_id ? 'rgba(255,255,255,0.2)' : 'white'; ?>;">
                                        <i class="fas fa-home"></i> <?php echo e($msg['bien_titre']); ?>
                                    </div>
                                <?php endif; ?>
                                
                                <p style="white-space: pre-line;"><?php echo e($msg['contenu']); ?></p>
                                
                                <p style="font-size: 0.75rem; margin-top: 0.5rem; 
                                          opacity: <?php echo $msg['id_expediteur'] == $user_id ? '0.9' : '0.6'; ?>;">
                                    <?php echo formatDateTime($msg['date_envoi']); ?>
                                </p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <!-- Formulaire d'envoi -->
                <div style="padding: 1.5rem; border-top: 1px solid var(--border-color);">
                    <form method="POST" action="">
                        <input type="hidden" name="destinataire_id" value="<?php echo $selected_conversation; ?>">
                        <input type="hidden" name="bien_id" value="<?php echo $bien_id; ?>">
                        
                        <?php if($bien_info): ?>
                            <div style="background: var(--bg-light); padding: 0.75rem; border-radius: 8px; margin-bottom: 1rem;">
                                <strong>Bien concerné:</strong> <?php echo e($bien_info['titre']); ?>
                            </div>
                        <?php endif; ?>
                        
                        <input type="text" name="objet" class="form-control" 
                               placeholder="Objet (optionnel)" style="margin-bottom: 1rem;">
                        
                        <div style="display: flex; gap: 1rem;">
                            <textarea name="contenu" class="form-control" rows="3" 
                                      placeholder="Votre message..." required style="flex: 1;"></textarea>
                            <button type="submit" name="send_message" class="btn btn-primary" 
                                    style="height: fit-content;">
                                <i class="fas fa-paper-plane"></i> Envoyer
                            </button>
                        </div>
                    </form>
                </div>
            <?php else: ?>
                <div style="flex: 1; display: flex; align-items: center; justify-content: center; 
                            flex-direction: column; color: var(--text-light);">
                    <i class="fas fa-comments" style="font-size: 4rem; margin-bottom: 1rem; opacity: 0.3;"></i>
                    <p>Sélectionnez une conversation pour commencer</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// Auto-scroll vers le dernier message
const container = document.getElementById('messagesContainer');
if(container) {
    container.scrollTop = container.scrollHeight;
}
</script>

<?php require_once '../../includes/footer.php'; ?>