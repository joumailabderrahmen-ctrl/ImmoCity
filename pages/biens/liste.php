<?php
$page_title = "Recherche de biens";
require_once '../../includes/header.php';

$database = new Database();
$db = $database->getConnection();

// Récupération des filtres
$type_transaction = $_GET['type_transaction'] ?? '';
$categorie = $_GET['categorie'] ?? '';
$localisation = $_GET['localisation'] ?? '';
$prix_min = $_GET['prix_min'] ?? '';
$prix_max = $_GET['prix_max'] ?? '';
$surface_min = $_GET['surface_min'] ?? '';
$nb_chambres = $_GET['nb_chambres'] ?? '';
$etat = $_GET['etat'] ?? '';
$tri = $_GET['tri'] ?? 'recent';

// Paramètres de pagination
$biens_par_page = 4;
$page = $_GET['page'] ?? 1;
$page = max(1, (int)$page); // S'assurer que c'est un entier positif
$offset = ($page - 1) * $biens_par_page;

// Construction de la requête pour compter le total
$query_count = "SELECT COUNT(*) as total 
          FROM Bien b
          LEFT JOIN Type t ON b.id_type = t.id_type
          LEFT JOIN Categorie c ON t.id_categorie = c.id_categorie
          LEFT JOIN Quartier q ON b.id_quartier = q.id_quartier
          LEFT JOIN Commune co ON q.id_commune = co.id_commune
          WHERE b.statut = 'disponible'";

$params = [];

if ($type_transaction) {
    $query_count .= " AND b.type_transaction = :type_transaction";
    $params[':type_transaction'] = $type_transaction;
}

if ($categorie) {
    $query_count .= " AND t.id_categorie = :categorie";
    $params[':categorie'] = $categorie;
}

if ($localisation) {
    $query_count .= " AND (q.nom_quartier LIKE :loc OR co.nom_commune LIKE :loc)";
    $params[':loc'] = "%$localisation%";
}

if ($prix_min) {
    $query_count .= " AND b.prix >= :prix_min";
    $params[':prix_min'] = $prix_min;
}

if ($prix_max) {
    $query_count .= " AND b.prix <= :prix_max";
    $params[':prix_max'] = $prix_max;
}

if ($surface_min) {
    $query_count .= " AND b.surface >= :surface_min";
    $params[':surface_min'] = $surface_min;
}

if ($nb_chambres) {
    $query_count .= " AND b.nb_chambres >= :nb_chambres";
    $params[':nb_chambres'] = $nb_chambres;
}

if ($etat) {
    $query_count .= " AND b.etat = :etat";
    $params[':etat'] = $etat;
}

// Compter le total des biens
$stmt_count = $db->prepare($query_count);
foreach ($params as $key => $value) {
    $stmt_count->bindValue($key, $value);
}
$stmt_count->execute();
$total_biens = $stmt_count->fetch()['total'];
$total_pages = ceil($total_biens / $biens_par_page);

// Construction de la requête pour récupérer les biens avec pagination
$query = "SELECT b.*, t.nom_type, c.nom_categorie, q.nom_quartier, co.nom_commune,
                 m.url_media, u.prenom, u.nom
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
          WHERE b.statut = 'disponible'";

// Les conditions WHERE sont déjà dans $query_count, on les réutilise
if ($type_transaction) {
    $query .= " AND b.type_transaction = :type_transaction";
}

if ($categorie) {
    $query .= " AND t.id_categorie = :categorie";
}

if ($localisation) {
    $query .= " AND (q.nom_quartier LIKE :loc OR co.nom_commune LIKE :loc)";
}

if ($prix_min) {
    $query .= " AND b.prix >= :prix_min";
}

if ($prix_max) {
    $query .= " AND b.prix <= :prix_max";
}

if ($surface_min) {
    $query .= " AND b.surface >= :surface_min";
}

if ($nb_chambres) {
    $query .= " AND b.nb_chambres >= :nb_chambres";
}

if ($etat) {
    $query .= " AND b.etat = :etat";
}

// Tri
switch ($tri) {
    case 'prix_asc':
        $query .= " ORDER BY b.prix ASC";
        break;
    case 'prix_desc':
        $query .= " ORDER BY b.prix DESC";
        break;
    case 'surface':
        $query .= " ORDER BY b.surface DESC";
        break;
    default:
        $query .= " ORDER BY b.date_creation DESC";
}

// Ajout de la pagination
$query .= " LIMIT :limit OFFSET :offset";

// Exécuter la requête paginée
$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $biens_par_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$biens = $stmt->fetchAll();

// Calculer le nombre de résultats affichés
$debut = ($page - 1) * $biens_par_page + 1;
$fin = min($page * $biens_par_page, $total_biens);

// Récupérer les catégories pour les filtres
$query_cat = "SELECT * FROM Categorie ORDER BY nom_categorie";
$stmt_cat = $db->prepare($query_cat);
$stmt_cat->execute();
$categories = $stmt_cat->fetchAll();
?>

<div class="container" style="margin-top: 2rem; margin-bottom: 4rem;">
    <h1 style="margin-bottom: 2rem;">
        <i class="fas fa-search"></i> Recherche de biens
        <span style="font-size: 1rem; color: var(--text-light); font-weight: normal;">
            (<?php echo $total_biens; ?> résultat<?php echo $total_biens > 1 ? 's' : ''; ?>)
        </span>
    </h1>

    <div style="display: grid; grid-template-columns: 300px 1fr; gap: 2rem;">
        <!-- Filtres Latéraux -->
        <div
            style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow); height: fit-content; position: sticky; top: 100px;">
            <h3 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                <i class="fas fa-filter"></i> Filtres
            </h3>

            <form method="GET" action="">
                <!-- Conserver la page dans les paramètres du formulaire -->
                <?php if (isset($_GET['page'])): ?>
                    <input type="hidden" name="page" value="1">
                <?php endif; ?>

                <div class="form-group">
                    <label>Type de transaction</label>
                    <select name="type_transaction" class="form-control">
                        <option value="">Tous</option>
                        <option value="vente" <?php echo $type_transaction == 'vente' ? 'selected' : ''; ?>>Vente</option>
                        <option value="location" <?php echo $type_transaction == 'location' ? 'selected' : ''; ?>>Location
                        </option>
                        <option value="vacation" <?php echo $type_transaction == 'vacation' ? 'selected' : ''; ?>>Vacation
                        </option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Catégorie</label>
                    <select name="categorie" class="form-control">
                        <option value="">Toutes</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo $cat['id_categorie']; ?>" <?php echo $categorie == $cat['id_categorie'] ? 'selected' : ''; ?>>
                                <?php echo e($cat['nom_categorie']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Localisation</label>
                    <input type="text" name="localisation" class="form-control" placeholder="Ville, quartier..."
                        value="<?php echo e($localisation); ?>">
                </div>

                <div class="form-group">
                    <label>Prix (DH)</label>
                    <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                        <input type="number" name="prix_min" class="form-control" placeholder="Min"
                            value="<?php echo e($prix_min); ?>">
                        <input type="number" name="prix_max" class="form-control" placeholder="Max"
                            value="<?php echo e($prix_max); ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label>Surface min (m²)</label>
                    <input type="number" name="surface_min" class="form-control" placeholder="Surface minimale"
                        value="<?php echo e($surface_min); ?>">
                </div>

                <div class="form-group">
                    <label>Chambres min</label>
                    <select name="nb_chambres" class="form-control">
                        <option value="">Tous</option>
                        <option value="1" <?php echo $nb_chambres == '1' ? 'selected' : ''; ?>>1+</option>
                        <option value="2" <?php echo $nb_chambres == '2' ? 'selected' : ''; ?>>2+</option>
                        <option value="3" <?php echo $nb_chambres == '3' ? 'selected' : ''; ?>>3+</option>
                        <option value="4" <?php echo $nb_chambres == '4' ? 'selected' : ''; ?>>4+</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>État</label>
                    <select name="etat" class="form-control">
                        <option value="">Tous</option>
                        <option value="Neuf" <?php echo $etat == 'Neuf' ? 'selected' : ''; ?>>Neuf</option>
                        <option value="Excellent" <?php echo $etat == 'Excellent' ? 'selected' : ''; ?>>Excellent</option>
                        <option value="Bon état" <?php echo $etat == 'Bon état' ? 'selected' : ''; ?>>Bon état</option>
                        <option value="Rénové" <?php echo $etat == 'Rénové' ? 'selected' : ''; ?>>Rénové</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 1rem;">
                    <i class="fas fa-search"></i> Rechercher
                </button>

                <a href="liste.php" class="btn btn-outline"
                    style="width: 100%; margin-top: 0.5rem; display: block; text-align: center;">
                    <i class="fas fa-redo"></i> Réinitialiser
                </a>
            </form>
        </div>

        <!-- Résultats -->
        <div>
            <!-- Tri -->
            <div
                style="background: white; padding: 1rem; border-radius: 12px; box-shadow: var(--shadow); margin-bottom: 2rem; display: flex; justify-content: space-between; align-items: center;">
                <span style="font-weight: 600;">
                    Affichage de <?php echo $debut; ?> à <?php echo $fin; ?> sur <?php echo $total_biens; ?> 
                    bien<?php echo $total_biens > 1 ? 's' : ''; ?>
                </span>

                <form method="GET" style="display: flex; gap: 0.5rem; align-items: center;">
                    <?php foreach ($_GET as $key => $value): ?>
                        <?php if ($key != 'tri' && $key != 'page' && $value): ?>
                            <input type="hidden" name="<?php echo $key; ?>" value="<?php echo e($value); ?>">
                        <?php endif; ?>
                    <?php endforeach; ?>

                    <label style="margin: 0; font-weight: normal;">Trier par:</label>
                    <select name="tri" class="form-control" style="width: auto;" onchange="this.form.submit()">
                        <option value="recent" <?php echo $tri == 'recent' ? 'selected' : ''; ?>>Plus récent</option>
                        <option value="prix_asc" <?php echo $tri == 'prix_asc' ? 'selected' : ''; ?>>Prix croissant
                        </option>
                        <option value="prix_desc" <?php echo $tri == 'prix_desc' ? 'selected' : ''; ?>>Prix décroissant
                        </option>
                        <option value="surface" <?php echo $tri == 'surface' ? 'selected' : ''; ?>>Surface</option>
                    </select>
                </form>
            </div>

            <!-- Grille de biens -->
            <?php if (count($biens) > 0): ?>
                <div class="properties-grid" style="grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));">
                    <?php foreach ($biens as $bien): ?>
                        <div class="property-card"
                            onclick="window.location.href='detail.php?id=<?php echo $bien['id_bien']; ?>'">
                            <div style="position: relative;">
                                <img src="<?php echo '../../' . $bien['url_media'] ?: '../../assets/images/placeholder.jpg'; ?>"
                                    alt="<?php echo e($bien['titre']); ?>" class="property-image">
                                <span class="property-badge" style="position: absolute;">
                                    <?php echo ucfirst($bien['type_transaction']); ?>
                                </span>
                                <?php if (isLoggedIn()): ?>
                                    <button onclick="event.stopPropagation(); toggleFavoris(<?php echo $bien['id_bien']; ?>);"
                                        style="position: absolute; top: 1rem; left: 1rem; background: white; 
                                                   border: none; width: 40px; height: 40px; border-radius: 50%; 
                                                   cursor: pointer; box-shadow: var(--shadow);"
                                        data-bien-id="<?php echo $bien['id_bien']; ?>">
                                        <i class="far fa-heart" style="color: var(--danger); font-size: 1.2rem;"></i>
                                    </button>
                                <?php endif; ?>
                            </div>

                            <div class="property-content">
                                <h3 class="property-title"><?php echo e($bien['titre']); ?></h3>

                                <p class="property-location">
                                    <i class="fas fa-map-marker-alt"></i>
                                    <?php echo e($bien['nom_quartier'] . ', ' . $bien['nom_commune']); ?>
                                </p>

                                <div class="property-features">
                                    <?php if ($bien['surface']): ?>
                                        <span><i class="fas fa-ruler-combined"></i> <?php echo $bien['surface']; ?> m²</span>
                                    <?php endif; ?>

                                    <?php if ($bien['nb_chambres']): ?>
                                        <span><i class="fas fa-bed"></i> <?php echo $bien['nb_chambres']; ?></span>
                                    <?php endif; ?>

                                    <?php if ($bien['nb_salles_bain']): ?>
                                        <span><i class="fas fa-bath"></i> <?php echo $bien['nb_salles_bain']; ?></span>
                                    <?php endif; ?>
                                </div>

                                <div class="property-price">
                                    <?php echo formatPrice($bien['prix']); ?>
                                    <?php if ($bien['type_transaction'] == 'location'): ?>
                                        <span style="font-size: 0.9rem; color: var(--text-light);">/mois</span>
                                    <?php endif; ?>
                                </div>

                                <div class="property-footer">
                                    <span style="font-size: 0.85rem; color: var(--text-light);">
                                        <i class="fas fa-eye"></i> <?php echo $bien['vue_count']; ?>
                                    </span>
                                    <span style="font-size: 0.85rem; color: var(--text-light);">
                                        <?php echo timeAgo($bien['date_creation']); ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div style="background: white; padding: 1.5rem; border-radius: 12px; 
                                box-shadow: var(--shadow); margin-top: 2rem; display: flex; 
                                justify-content: center; align-items: center; gap: 0.5rem;">
                        
                        <!-- Bouton Précédent -->
                        <?php if ($page > 1): ?>
                            <a href="?<?php 
                                $params = $_GET;
                                $params['page'] = $page - 1;
                                echo http_build_query($params);
                            ?>" class="btn btn-outline" style="padding: 0.5rem 1rem;">
                                <i class="fas fa-chevron-left"></i> Précédent
                            </a>
                        <?php endif; ?>

                        <!-- Numéros de page -->
                        <?php
                        $max_visible_pages = 5;
                        $start_page = max(1, $page - floor($max_visible_pages / 2));
                        $end_page = min($total_pages, $start_page + $max_visible_pages - 1);
                        $start_page = max(1, $end_page - $max_visible_pages + 1);
                        
                        if ($start_page > 1): ?>
                            <a href="?<?php 
                                $params = $_GET;
                                $params['page'] = 1;
                                echo http_build_query($params);
                            ?>" class="btn btn-outline" style="padding: 0.5rem 0.75rem;">1</a>
                            <?php if ($start_page > 2): ?>
                                <span style="padding: 0.5rem;">...</span>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                            <?php if ($i == $page): ?>
                                <span class="btn btn-primary" style="padding: 0.5rem 0.75rem;"><?php echo $i; ?></span>
                            <?php else: ?>
                                <a href="?<?php 
                                    $params = $_GET;
                                    $params['page'] = $i;
                                    echo http_build_query($params);
                                ?>" class="btn btn-outline" style="padding: 0.5rem 0.75rem;">
                                    <?php echo $i; ?>
                                </a>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php if ($end_page < $total_pages): ?>
                            <?php if ($end_page < $total_pages - 1): ?>
                                <span style="padding: 0.5rem;">...</span>
                            <?php endif; ?>
                            <a href="?<?php 
                                $params = $_GET;
                                $params['page'] = $total_pages;
                                echo http_build_query($params);
                            ?>" class="btn btn-outline" style="padding: 0.5rem 0.75rem;">
                                <?php echo $total_pages; ?>
                            </a>
                        <?php endif; ?>

                        <!-- Bouton Suivant -->
                        <?php if ($page < $total_pages): ?>
                            <a href="?<?php 
                                $params = $_GET;
                                $params['page'] = $page + 1;
                                echo http_build_query($params);
                            ?>" class="btn btn-outline" style="padding: 0.5rem 1rem;">
                                Suivant <i class="fas fa-chevron-right"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
            <?php else: ?>
                <div style="background: white; padding: 4rem 2rem; border-radius: 12px; 
                            box-shadow: var(--shadow); text-align: center;">
                    <i class="fas fa-search" style="font-size: 4rem; color: var(--text-light); margin-bottom: 1rem;"></i>
                    <h3 style="color: var(--text-light);">Aucun bien trouvé</h3>
                    <p style="color: var(--text-light);">Essayez de modifier vos critères de recherche</p>
                    <a href="liste.php" class="btn btn-primary" style="margin-top: 1rem;">
                        Voir tous les biens
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>