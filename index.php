<?php
$page_title = "Accueil";
require_once 'includes/header.php';

// Connexion à la base de données
$database = new Database();
$db = $database->getConnection();

// Récupérer les catégories
$query_categories = "SELECT * FROM Categorie LIMIT 6";
$stmt_categories = $db->prepare($query_categories);
$stmt_categories->execute();
$categories = $stmt_categories->fetchAll();

// Récupérer les biens récents (6 derniers)
$query_biens = "SELECT b.*, t.nom_type, c.nom_categorie, q.nom_quartier, co.nom_commune, 
                       m.url_media,
                       CONCAT(u.prenom, ' ', u.nom) as nom_proprietaire
                FROM Bien b
                LEFT JOIN Type t ON b.id_type = t.id_type
                LEFT JOIN Categorie c ON t.id_categorie = c.id_categorie
                LEFT JOIN Quartier q ON b.id_quartier = q.id_quartier
                LEFT JOIN Commune co ON q.id_commune = co.id_commune
                LEFT JOIN Utilisateur u ON b.id_utilisateur = u.id_utilisateur
                LEFT JOIN (
                    SELECT id_bien, url_media 
                    FROM Media 
                    WHERE is_principal = 1
                ) m ON b.id_bien = m.id_bien
                WHERE b.statut = 'disponible'
                ORDER BY b.date_creation DESC
                LIMIT 6";
$stmt_biens = $db->prepare($query_biens);
$stmt_biens->execute();
$biens_recents = $stmt_biens->fetchAll();

// Statistiques
$query_stats = "SELECT 
                (SELECT COUNT(*) FROM Bien WHERE statut = 'disponible') as total_biens,
                (SELECT COUNT(*) FROM Utilisateur WHERE role = 'agent' AND verified = 1) as total_agents,
                (SELECT COUNT(*) FROM Transaction WHERE statut = 'finalisée') as total_transactions";
$stmt_stats = $db->prepare($query_stats);
$stmt_stats->execute();
$stats = $stmt_stats->fetch();
?>

<!-- Hero Section -->
<section class="hero">
    <div class="hero-content">
        <h1>Trouvez Votre Bien Idéal au Maroc</h1>
        <p>Des milliers de biens immobiliers vérifiés pour vente, location et vacation</p>
        
        <!-- Search Bar -->
        <div class="search-bar">
            <form action="pages/biens/liste.php" method="GET" class="search-form">
                <div class="form-group">
                    <label for="type_transaction">Type</label>
                    <select name="type_transaction" id="type_transaction" class="form-control">
                        <option value="">Tous</option>
                        <option value="vente">Vente</option>
                        <option value="location">Location</option>
                        <option value="vacation">Vacation</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="categorie">Catégorie</label>
                    <select name="categorie" id="categorie" class="form-control">
                        <option value="">Toutes</option>
                        <?php foreach($categories as $cat): ?>
                            <option value="<?php echo $cat['id_categorie']; ?>">
                                <?php echo e($cat['nom_categorie']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="localisation">Localisation</label>
                    <input type="text" name="localisation" id="localisation" 
                           class="form-control" placeholder="Ville, quartier...">
                </div>
                
                <div class="form-group">
                    <label for="prix_max">Prix max</label>
                    <input type="number" name="prix_max" id="prix_max" 
                           class="form-control" placeholder="Prix maximum">
                </div>
                
                <div class="form-group" style="align-self: end;">
                    <button type="submit" class="btn btn-primary" style="width: 100%;">
                        <i class="fas fa-search"></i> Rechercher
                    </button>
                </div>
            </form>
        </div>
    </div>
</section>

<!-- Statistiques -->
<section class="container">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 2rem; margin: 3rem 0;">
        <div style="background: white; padding: 2rem; border-radius: 12px; text-align: center; box-shadow: var(--shadow);">
            <i class="fas fa-home" style="font-size: 3rem; color: var(--primary-color); margin-bottom: 1rem;"></i>
            <h3 style="font-size: 2rem; color: var(--primary-color);"><?php echo number_format($stats['total_biens']); ?></h3>
            <p>Biens Disponibles</p>
        </div>
        
        <div style="background: white; padding: 2rem; border-radius: 12px; text-align: center; box-shadow: var(--shadow);">
            <i class="fas fa-user-tie" style="font-size: 3rem; color: var(--secondary-color); margin-bottom: 1rem;"></i>
            <h3 style="font-size: 2rem; color: var(--secondary-color);"><?php echo number_format($stats['total_agents']); ?></h3>
            <p>Agents Vérifiés</p>
        </div>
        
        <div style="background: white; padding: 2rem; border-radius: 12px; text-align: center; box-shadow: var(--shadow);">
            <i class="fas fa-check-circle" style="font-size: 3rem; color: var(--success); margin-bottom: 1rem;"></i>
            <h3 style="font-size: 2rem; color: var(--success);"><?php echo number_format($stats['total_transactions']); ?></h3>
            <p>Transactions Réussies</p>
        </div>
    </div>
</section>

<!-- Catégories Populaires -->
<section class="container">
    <h2 class="text-center" style="margin-bottom: 2rem; font-size: 2rem;">Parcourir par Catégorie</h2>
    
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1.5rem;">
        <?php foreach($categories as $cat): ?>
            <a href="pages/biens/liste.php?categorie=<?php echo $cat['id_categorie']; ?>" 
               style="background: white; padding: 2rem; border-radius: 12px; text-align: center; 
                      box-shadow: var(--shadow); transition: var(--transition);"
               onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='var(--shadow-hover)';"
               onmouseout="this.style.transform=''; this.style.boxShadow='var(--shadow)';">
                <i class="<?php echo $cat['icone'] ?: 'fas fa-building'; ?>" 
                   style="font-size: 2.5rem; color: var(--primary-color); margin-bottom: 1rem;"></i>
                <h3 style="font-size: 1.1rem; color: var(--text-dark);">
                    <?php echo e($cat['nom_categorie']); ?>
                </h3>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<!-- Biens Récents -->
<section class="container">
    <h2 class="text-center" style="margin: 3rem 0 2rem; font-size: 2rem;">Biens Récemment Ajoutés</h2>
    
    <div class="properties-grid">
        <?php foreach($biens_recents as $bien): ?>
            <div class="property-card" onclick="window.location.href='pages/biens/detail.php?id=<?php echo $bien['id_bien']; ?>'">
                <div style="position: relative;">
                    <img src="<?php echo './' .$bien['url_media'] ?: 'assets/images/placeholder.jpg'; ?>" 
                         alt="<?php echo e($bien['titre']); ?>" 
                         class="property-image">
                    <span class="property-badge" style="position: absolute;">
                        <?php echo ucfirst($bien['type_transaction']); ?>
                    </span>
                </div>
                
                <div class="property-content">
                    <h3 class="property-title"><?php echo e($bien['titre']); ?></h3>
                    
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
                            <i class="fas fa-eye"></i> <?php echo $bien['vue_count']; ?> vues
                        </span>
                        <span style="font-size: 0.85rem; color: var(--text-light);">
                            <?php echo timeAgo($bien['date_creation']); ?>
                        </span>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    
    <div class="text-center" style="margin-top: 3rem;">
        <a href="pages/biens/liste.php" class="btn btn-primary btn-lg">
            Voir Tous les Biens <i class="fas fa-arrow-right"></i>
        </a>
    </div>
</section>

<!-- Call to Action -->
<section style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-dark) 100%); 
                color: white; padding: 4rem 2rem; margin-top: 4rem; text-align: center;">
    <div class="container">
        <h2 style="font-size: 2.5rem; margin-bottom: 1rem;">Vous avez un bien à vendre ou à louer ?</h2>
        <p style="font-size: 1.2rem; margin-bottom: 2rem; opacity: 0.9;">
            Publiez votre annonce gratuitement et touchez des milliers d'acheteurs potentiels
        </p>
        <a href="pages/biens/publier.php" class="btn btn-secondary" style="font-size: 1.1rem; padding: 1rem 2rem;">
            <i class="fas fa-plus-circle"></i> Publier une Annonce
        </a>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>