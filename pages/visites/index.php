<?php
$page_title = "Mes Visites";
require_once '../../includes/header.php';

if(!isLoggedIn()) {
    setFlash('danger', 'Vous devez être connecté');
    redirect('/pages/auth/login.php');
}

$database = new Database();
$db = $database->getConnection();
$user_id = $_SESSION['user_id'];

// Traitement planification visite
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['planifier_visite'])) {
    $bien_id = $_POST['bien_id'];
    $date_visite = $_POST['date_visite'] . ' ' . $_POST['heure_visite'];
    $duree = $_POST['duree_estimee'] ?: 30;
    $notes = trim($_POST['notes']);
    
    $insert_query = "INSERT INTO Visite (id_bien, id_client, date_visite, duree_estimee, notes, statut)
                    VALUES (:bien_id, :client_id, :date_visite, :duree, :notes, 'planifiée')";
    $stmt = $db->prepare($insert_query);
    $stmt->bindParam(':bien_id', $bien_id);
    $stmt->bindParam(':client_id', $user_id);
    $stmt->bindParam(':date_visite', $date_visite);
    $stmt->bindParam(':duree', $duree);
    $stmt->bindParam(':notes', $notes);
    
    if($stmt->execute()) {
        setFlash('success', 'Visite planifiée avec succès');
        redirect('./pages/visites/index.php');
    }
}

// Traitement annulation
if(isset($_GET['annuler'])) {
    $visite_id = $_GET['annuler'];
    $update_query = "UPDATE Visite SET statut = 'annulée' 
                    WHERE id_visite = :visite_id AND id_client = :user_id";
    $stmt = $db->prepare($update_query);
    $stmt->bindParam(':visite_id', $visite_id);
    $stmt->bindParam(':user_id', $user_id);
    
    if($stmt->execute()) {
        setFlash('success', 'Visite annulée');
        redirect('/pages/visites/index.php');
    }
}

// Récupérer les visites
$role = $_SESSION['role'];

if($role == 'agent') {
    // Pour les agents : visites des biens qu'ils gèrent
    $query = "SELECT v.*, b.titre, b.id_bien, q.nom_quartier, co.nom_commune,
              u.prenom as client_prenom, u.nom as client_nom, u.num_telephone as client_tel
              FROM Visite v
              JOIN Bien b ON v.id_bien = b.id_bien
              LEFT JOIN Quartier q ON b.id_quartier = q.id_quartier
              LEFT JOIN Commune co ON q.id_commune = co.id_commune
              JOIN Utilisateur u ON v.id_client = u.id_utilisateur
              WHERE b.id_utilisateur = :user_id
              ORDER BY v.date_visite DESC";
} else {
    // Pour les clients : leurs propres visites
    $query = "SELECT v.*, b.titre, b.id_bien, q.nom_quartier, co.nom_commune,
              u.prenom as agent_prenom, u.nom as agent_nom, u.num_telephone as agent_tel
              FROM Visite v
              JOIN Bien b ON v.id_bien = b.id_bien
              LEFT JOIN Quartier q ON b.id_quartier = q.id_quartier
              LEFT JOIN Commune co ON q.id_commune = co.id_commune
              LEFT JOIN Utilisateur u ON v.id_agent = u.id_utilisateur
              WHERE v.id_client = :user_id
              ORDER BY v.date_visite DESC";
}

$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$visites = $stmt->fetchAll();

// Filtrer par statut
$visites_planifiees = array_filter($visites, fn($v) => $v['statut'] == 'planifiée');
$visites_realisees = array_filter($visites, fn($v) => $v['statut'] == 'réalisée');
$visites_annulees = array_filter($visites, fn($v) => $v['statut'] == 'annulée');

// Bien pour planifier visite
$bien_id = $_GET['bien'] ?? null;
$bien_info = null;
if($bien_id) {
    $bien_query = "SELECT b.*, u.prenom, u.nom, u.num_telephone, q.nom_quartier, co.nom_commune
                   FROM Bien b
                   JOIN Utilisateur u ON b.id_utilisateur = u.id_utilisateur
                   LEFT JOIN Quartier q ON b.id_quartier = q.id_quartier
                   LEFT JOIN Commune co ON q.id_commune = co.id_commune
                   WHERE b.id_bien = :bien_id";
    $stmt_bien = $db->prepare($bien_query);
    $stmt_bien->bindParam(':bien_id', $bien_id);
    $stmt_bien->execute();
    $bien_info = $stmt_bien->fetch();
}
?>

<div class="container" style="margin-top: 2rem; margin-bottom: 4rem;">
    <h1 style="margin-bottom: 2rem;">
        <i class="fas fa-calendar-check"></i> Gestion des Visites
    </h1>
    
    <!-- Statistiques -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Planifiées</p>
                    <h2 style="font-size: 2rem; color: var(--warning);"><?php echo count($visites_planifiees); ?></h2>
                </div>
                <i class="fas fa-clock" style="font-size: 3rem; color: var(--warning); opacity: 0.2;"></i>
            </div>
        </div>
        
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Réalisées</p>
                    <h2 style="font-size: 2rem; color: var(--success);"><?php echo count($visites_realisees); ?></h2>
                </div>
                <i class="fas fa-check-circle" style="font-size: 3rem; color: var(--success); opacity: 0.2;"></i>
            </div>
        </div>
        
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Annulées</p>
                    <h2 style="font-size: 2rem; color: var(--danger);"><?php echo count($visites_annulees); ?></h2>
                </div>
                <i class="fas fa-times-circle" style="font-size: 3rem; color: var(--danger); opacity: 0.2;"></i>
            </div>
        </div>
        
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Total</p>
                    <h2 style="font-size: 2rem; color: var(--primary-color);"><?php echo count($visites); ?></h2>
                </div>
                <i class="fas fa-calendar-alt" style="font-size: 3rem; color: var(--primary-color); opacity: 0.2;"></i>
            </div>
        </div>
    </div>
    
    <?php if($bien_info): ?>
        <!-- Formulaire Planification -->
        <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow); margin-bottom: 2rem;">
            <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                <i class="fas fa-calendar-plus"></i> Planifier une Visite
            </h2>
            
            <div style="background: var(--bg-light); padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem;">
                <h3 style="margin-bottom: 0.5rem;"><?php echo e($bien_info['titre']); ?></h3>
                <p style="color: var(--text-light); margin-bottom: 0.5rem;">
                    <i class="fas fa-map-marker-alt"></i> 
                    <?php echo e($bien_info['nom_quartier'] . ', ' . $bien_info['nom_commune']); ?>
                </p>
                <p style="color: var(--primary-color); font-weight: bold;">
                    <?php echo formatPrice($bien_info['prix']); ?>
                </p>
                <p style="color: var(--text-light); font-size: 0.9rem;">
                    <strong>Propriétaire:</strong> <?php echo e($bien_info['prenom'] . ' ' . $bien_info['nom']); ?>
                    <?php if($bien_info['num_telephone']): ?>
                        | <i class="fas fa-phone"></i> <?php echo e($bien_info['num_telephone']); ?>
                    <?php endif; ?>
                </p>
            </div>
            
            <form method="POST" action="">
                <input type="hidden" name="bien_id" value="<?php echo $bien_id; ?>">
                
                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1rem;">
                    <div class="form-group">
                        <label for="date_visite">Date de visite *</label>
                        <input type="date" id="date_visite" name="date_visite" class="form-control" 
                               required min="<?php echo date('Y-m-d'); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="heure_visite">Heure *</label>
                        <input type="time" id="heure_visite" name="heure_visite" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="duree_estimee">Durée (minutes)</label>
                        <select id="duree_estimee" name="duree_estimee" class="form-control">
                            <option value="30">30 min</option>
                            <option value="60">1 heure</option>
                            <option value="90">1h30</option>
                            <option value="120">2 heures</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="notes">Notes / Commentaires</label>
                    <textarea id="notes" name="notes" class="form-control" rows="3"
                              placeholder="Précisions sur la visite, questions particulières..."></textarea>
                </div>
                
                <button type="submit" name="planifier_visite" class="btn btn-primary">
                    <i class="fas fa-check"></i> Planifier la Visite
                </button>
            </form>
        </div>
    <?php endif; ?>
    
    <!-- Onglets -->
    <div style="background: white; border-radius: 12px; box-shadow: var(--shadow); overflow: hidden;">
        <div style="display: flex; border-bottom: 2px solid var(--border-color);">
            <button onclick="showTab('planifiees')" id="tab-planifiees" 
                    style="flex: 1; padding: 1rem; border: none; background: var(--primary-color); 
                           color: white; cursor: pointer; font-weight: 600;">
                <i class="fas fa-clock"></i> Planifiées (<?php echo count($visites_planifiees); ?>)
            </button>
            <button onclick="showTab('realisees')" id="tab-realisees"
                    style="flex: 1; padding: 1rem; border: none; background: white; 
                           color: var(--text-dark); cursor: pointer;">
                <i class="fas fa-check-circle"></i> Réalisées (<?php echo count($visites_realisees); ?>)
            </button>
            <button onclick="showTab('annulees')" id="tab-annulees"
                    style="flex: 1; padding: 1rem; border: none; background: white; 
                           color: var(--text-dark); cursor: pointer;">
                <i class="fas fa-times-circle"></i> Annulées (<?php echo count($visites_annulees); ?>)
            </button>
        </div>
        
        <div style="padding: 2rem;">
            <!-- Visites Planifiées -->
            <div id="content-planifiees">
                <?php if(count($visites_planifiees) > 0): ?>
                    <div style="display: grid; gap: 1rem;">
                        <?php foreach($visites_planifiees as $visite): ?>
                            <div style="padding: 1.5rem; border: 2px solid var(--warning); border-radius: 8px; background: #fff9e6;">
                                <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 1rem;">
                                    <div style="flex: 1;">
                                        <h3 style="margin-bottom: 0.5rem;">
                                            <a href="../biens/detail.php?id=<?php echo $visite['id_bien']; ?>">
                                                <?php echo e($visite['titre']); ?>
                                            </a>
                                        </h3>
                                        <p style="color: var(--text-light); margin-bottom: 0.5rem;">
                                            <i class="fas fa-map-marker-alt"></i> 
                                            <?php echo e($visite['nom_quartier'] . ', ' . $visite['nom_commune']); ?>
                                        </p>
                                    </div>
                                    <span style="background: var(--warning); color: white; padding: 0.5rem 1rem; 
                                                 border-radius: 20px; font-size: 0.9rem;">
                                        Planifiée
                                    </span>
                                </div>
                                
                                <div style="background: white; padding: 1rem; border-radius: 8px; margin-bottom: 1rem;">
                                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem;">
                                        <div>
                                            <strong><i class="fas fa-calendar"></i> Date:</strong><br>
                                            <?php echo formatDateTime($visite['date_visite']); ?>
                                        </div>
                                        <div>
                                            <strong><i class="fas fa-hourglass-half"></i> Durée:</strong><br>
                                            <?php echo $visite['duree_estimee']; ?> minutes
                                        </div>
                                    </div>
                                </div>
                                
                                <?php if($role == 'agent'): ?>
                                    <p style="margin-bottom: 1rem;">
                                        <strong><i class="fas fa-user"></i> Client:</strong> 
                                        <?php echo e($visite['client_prenom'] . ' ' . $visite['client_nom']); ?>
                                        <?php if($visite['client_tel']): ?>
                                            | <a href="tel:<?php echo $visite['client_tel']; ?>" style="color: var(--success);">
                                                <i class="fas fa-phone"></i> <?php echo $visite['client_tel']; ?>
                                            </a>
                                        <?php endif; ?>
                                    </p>
                                <?php else: ?>
                                    <?php if($visite['agent_prenom']): ?>
                                        <p style="margin-bottom: 1rem;">
                                            <strong><i class="fas fa-user-tie"></i> Agent:</strong> 
                                            <?php echo e($visite['agent_prenom'] . ' ' . $visite['agent_nom']); ?>
                                            <?php if($visite['agent_tel']): ?>
                                                | <a href="tel:<?php echo $visite['agent_tel']; ?>" style="color: var(--success);">
                                                    <i class="fas fa-phone"></i> <?php echo $visite['agent_tel']; ?>
                                                </a>
                                            <?php endif; ?>
                                        </p>
                                    <?php endif; ?>
                                <?php endif; ?>
                                
                                <?php if($visite['notes']): ?>
                                    <p style="padding: 1rem; background: white; border-radius: 8px; margin-bottom: 1rem;">
                                        <strong>Notes:</strong><br>
                                        <?php echo nl2br(e($visite['notes'])); ?>
                                    </p>
                                <?php endif; ?>
                                
                                <?php if($role == 'client'): ?>
                                    <a href="?annuler=<?php echo $visite['id_visite']; ?>" 
                                       class="btn btn-danger"
                                       onclick="return confirm('Êtes-vous sûr de vouloir annuler cette visite ?')">
                                        <i class="fas fa-times"></i> Annuler la visite
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="text-align: center; color: var(--text-light); padding: 3rem;">
                        Aucune visite planifiée
                    </p>
                <?php endif; ?>
            </div>
            
            <!-- Visites Réalisées -->
            <div id="content-realisees" style="display: none;">
                <?php if(count($visites_realisees) > 0): ?>
                    <div style="display: grid; gap: 1rem;">
                        <?php foreach($visites_realisees as $visite): ?>
                            <div style="padding: 1.5rem; border: 1px solid var(--border-color); border-radius: 8px;">
                                <div style="display: flex; justify-content: space-between; align-items: start;">
                                    <div>
                                        <h3 style="margin-bottom: 0.5rem;">
                                            <a href="../biens/detail.php?id=<?php echo $visite['id_bien']; ?>">
                                                <?php echo e($visite['titre']); ?>
                                            </a>
                                        </h3>
                                        <p style="color: var(--text-light);">
                                            <?php echo formatDateTime($visite['date_visite']); ?>
                                        </p>
                                    </div>
                                    <span style="background: var(--success); color: white; padding: 0.5rem 1rem; 
                                                 border-radius: 20px; font-size: 0.9rem;">
                                        <i class="fas fa-check"></i> Réalisée
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="text-align: center; color: var(--text-light); padding: 3rem;">
                        Aucune visite réalisée
                    </p>
                <?php endif; ?>
            </div>
            
            <!-- Visites Annulées -->
            <div id="content-annulees" style="display: none;">
                <?php if(count($visites_annulees) > 0): ?>
                    <div style="display: grid; gap: 1rem;">
                        <?php foreach($visites_annulees as $visite): ?>
                            <div style="padding: 1.5rem; border: 1px solid var(--border-color); border-radius: 8px; opacity: 0.7;">
                                <div style="display: flex; justify-content: space-between; align-items: start;">
                                    <div>
                                        <h3 style="margin-bottom: 0.5rem;">
                                            <a href="../biens/detail.php?id=<?php echo $visite['id_bien']; ?>">
                                                <?php echo e($visite['titre']); ?>
                                            </a>
                                        </h3>
                                        <p style="color: var(--text-light);">
                                            <?php echo formatDateTime($visite['date_visite']); ?>
                                        </p>
                                    </div>
                                    <span style="background: var(--danger); color: white; padding: 0.5rem 1rem; 
                                                 border-radius: 20px; font-size: 0.9rem;">
                                        <i class="fas fa-times"></i> Annulée
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="text-align: center; color: var(--text-light); padding: 3rem;">
                        Aucune visite annulée
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
function showTab(tab) {
    // Cacher tous les contenus
    document.getElementById('content-planifiees').style.display = 'none';
    document.getElementById('content-realisees').style.display = 'none';
    document.getElementById('content-annulees').style.display = 'none';
    
    // Réinitialiser les styles des onglets
    document.getElementById('tab-planifiees').style.background = 'white';
    document.getElementById('tab-planifiees').style.color = 'var(--text-dark)';
    document.getElementById('tab-realisees').style.background = 'white';
    document.getElementById('tab-realisees').style.color = 'var(--text-dark)';
    document.getElementById('tab-annulees').style.background = 'white';
    document.getElementById('tab-annulees').style.color = 'var(--text-dark)';
    
    // Afficher le contenu sélectionné
    document.getElementById('content-' + tab).style.display = 'block';
    document.getElementById('tab-' + tab).style.background = 'var(--primary-color)';
    document.getElementById('tab-' + tab).style.color = 'white';
}
</script>

<?php require_once '../../includes/footer.php'; ?>