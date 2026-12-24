<?php
$page_title = "Mes Favoris";
require_once '../../includes/header.php';

if(!isLoggedIn()) {
    setFlash('danger', 'Vous devez être connecté pour accéder à vos favoris');
    redirect('/pages/auth/login.php');
}

$database = new Database();
$db = $database->getConnection();

// Récupérer les favoris
$query = "SELECT b.*, t.nom_type, c.nom_categorie, q.nom_quartier, co.nom_commune,
                 m.url_media, f.date_ajout
          FROM Favoris f
          JOIN Bien b ON f.id_bien = b.id_bien
          LEFT JOIN Type t ON b.id_type = t.id_type
          LEFT JOIN Categorie c ON t.id_categorie = c.id_categorie
          LEFT JOIN Quartier q ON b.id_quartier = q.id_quartier
          LEFT JOIN Commune co ON q.id_commune = co.id_commune
          LEFT JOIN (
              SELECT id_bien, url_media 
              FROM Media 
              WHERE is_principal = 1
          ) m ON b.id_bien = m.id_bien
          WHERE f.id_utilisateur = :user_id
          ORDER BY f.date_ajout DESC";

$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $_SESSION['user_id']);
$stmt->execute();
$favoris = $stmt->fetchAll();
?>

<div class="container" style="margin-top: 2rem; margin-bottom: 4rem;">
    <h1 style="margin-bottom: 2rem;">
        <i class="fas fa-heart" style="color: var(--danger);"></i> Mes Favoris
        <span style="font-size: 1rem; color: var(--text-light); font-weight: normal;">
            (<?php echo count($favoris); ?> bien<?php echo count($favoris) > 1 ? 's' : ''; ?>)
        </span>
    </h1>
    
    <?php if(count($favoris) > 0): ?>
        <div class="properties-grid">
            <?php foreach($favoris as $bien): ?>
                <div class="property-card">
                    <div style="position: relative;">
                        <img src="<?php echo '../../'. $bien['url_media'] ?: '../../assets/images/placeholder.jpg'; ?>" 
                             alt="<?php echo e($bien['titre']); ?>" 
                             class="property-image"
                             onclick="window.location.href='../biens/detail.php?id=<?php echo $bien['id_bien']; ?>'"
                             style="cursor: pointer;">
                        <span class="property-badge" style="position: absolute;">
                            <?php echo ucfirst($bien['type_transaction']); ?>
                        </span>
                        <button onclick="event.stopPropagation(); toggleFavoris(<?php echo $bien['id_bien']; ?>); location.reload();"
                                style="position: absolute; top: 1rem; left: 1rem; background: white; 
                                       border: none; width: 40px; height: 40px; border-radius: 50%; 
                                       cursor: pointer; box-shadow: var(--shadow);"
                                title="Retirer des favoris">
                            <i class="fas fa-heart" style="color: var(--danger); font-size: 1.2rem;"></i>
                        </button>
                    </div>
                    
                    <div class="property-content">
                        <h3 class="property-title">
                            <a href="../biens/detail.php?id=<?php echo $bien['id_bien']; ?>">
                                <?php echo e($bien['titre']); ?>
                            </a>
                        </h3>
                        
                        <p class="property-location">
                            <i class="fas fa-map-marker-alt"></i>
                            <?php echo e($bien['nom_quartier'] . ', ' . $bien['nom_commune']); ?>
                        </p>
                        
                        <div class="property-features">
                            <?php if($bien['surface']): ?>
                                <span><i class="fas fa-ruler-combined"></i> <?php echo $bien['surface']; ?> m²</span>
                            <?php endif; ?>
                            
                            <?php if($bien['nb_chambres']): ?>
                                <span><i class="fas fa-bed"></i> <?php echo $bien['nb_chambres']; ?></span>
                            <?php endif; ?>
                            
                            <?php if($bien['nb_salles_bain']): ?>
                                <span><i class="fas fa-bath"></i> <?php echo $bien['nb_salles_bain']; ?></span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="property-price">
                            <?php echo formatPrice($bien['prix']); ?>
                            <?php if($bien['type_transaction'] == 'location'): ?>
                                <span style="font-size: 0.9rem; color: var(--text-light);">/mois</span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="property-footer">
                            <span style="font-size: 0.85rem; color: var(--text-light);">
                                Statut: <strong><?php echo ucfirst($bien['statut']); ?></strong>
                            </span>
                            <span style="font-size: 0.85rem; color: var(--text-light);">
                                Ajouté <?php echo timeAgo($bien['date_ajout']); ?>
                            </span>
                        </div>
                        
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem; margin-top: 1rem;">
                            <a href="../biens/detail.php?id=<?php echo $bien['id_bien']; ?>" 
                               class="btn btn-primary" style="text-align: center; padding: 0.5rem;">
                                <i class="fas fa-eye"></i> Voir
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div style="background: white; padding: 4rem 2rem; border-radius: 12px; 
                    box-shadow: var(--shadow); text-align: center;">
            <i class="fas fa-heart-broken" style="font-size: 4rem; color: var(--text-light); margin-bottom: 1rem;"></i>
            <h3 style="color: var(--text-light); margin-bottom: 1rem;">Aucun favori pour le moment</h3>
            <p style="color: var(--text-light); margin-bottom: 2rem;">
                Commencez à ajouter des biens à vos favoris pour les retrouver facilement !
            </p>
            <a href="../biens/liste.php" class="btn btn-primary">
                <i class="fas fa-search"></i> Découvrir les biens
            </a>
        </div>
    <?php endif; ?>
</div>

<?php require_once '../../includes/footer.php'; ?>