<?php
require_once '../../includes/header.php';

$database = new Database();
$db = $database->getConnection();

$bien_id = $_GET['id'] ?? 0;

// Enregistrer la consultation
if ($bien_id) {
    $ip = $_SERVER['REMOTE_ADDR'];
    $user_agent = $_SERVER['HTTP_USER_AGENT'];
    $user_id = $_SESSION['user_id'] ?? null;

    $insert_stat = "INSERT INTO Statistique_Consultation (id_bien, id_utilisateur, ip_address, user_agent) 
                    VALUES (:bien_id, :user_id, :ip, :user_agent)";
    $stmt_stat = $db->prepare($insert_stat);
    $stmt_stat->bindParam(':bien_id', $bien_id);
    $stmt_stat->bindParam(':user_id', $user_id);
    $stmt_stat->bindParam(':ip', $ip);
    $stmt_stat->bindParam(':user_agent', $user_agent);
    $stmt_stat->execute();
}

// Récupérer les détails du bien
$query = "SELECT b.*, t.nom_type, c.nom_categorie, 
                 q.nom_quartier, co.nom_commune, p.nom_province, r.nom_region,
                 u.id_utilisateur, u.prenom, u.nom, u.email, u.num_telephone, 
                 u.photo_profil, u.description as agent_description, u.role,
                 (SELECT COUNT(*) FROM Bien WHERE id_utilisateur = u.id_utilisateur AND statut = 'disponible') as agent_biens_count
          FROM Bien b
          LEFT JOIN Type t ON b.id_type = t.id_type
          LEFT JOIN Categorie c ON t.id_categorie = c.id_categorie
          LEFT JOIN Quartier q ON b.id_quartier = q.id_quartier
          LEFT JOIN Commune co ON q.id_commune = co.id_commune
          LEFT JOIN Province p ON co.id_province = p.id_province
          LEFT JOIN Region r ON p.id_region = r.id_region
          LEFT JOIN Utilisateur u ON b.id_utilisateur = u.id_utilisateur
          WHERE b.id_bien = :bien_id";

$stmt = $db->prepare($query);
$stmt->bindParam(':bien_id', $bien_id);
$stmt->execute();
$bien = $stmt->fetch();

if (!$bien) {
    setFlash('danger', 'Ce bien n\'existe pas');
    redirect('/pages/biens/liste.php');
}

$page_title = $bien['titre'];

// Récupérer les médias
$query_media = "SELECT * FROM Media WHERE id_bien = :bien_id ORDER BY is_principal DESC, ordre ASC";
$stmt_media = $db->prepare($query_media);
$stmt_media->bindParam(':bien_id', $bien_id);
$stmt_media->execute();
$medias = $stmt_media->fetchAll();

// Récupérer les avis approuvés
$query_avis = "SELECT a.*, u.prenom, u.nom, u.photo_profil 
               FROM Avis a
               JOIN Utilisateur u ON a.id_utilisateur = u.id_utilisateur
               WHERE a.id_bien = :bien_id AND a.approuve = 1
               ORDER BY a.date_avis DESC";
$stmt_avis = $db->prepare($query_avis);
$stmt_avis->bindParam(':bien_id', $bien_id);
$stmt_avis->execute();
$avis = $stmt_avis->fetchAll();

// Calculer la moyenne des notes
$note_moyenne = 0;
if (count($avis) > 0) {
    $total = array_sum(array_column($avis, 'note'));
    $note_moyenne = $total / count($avis);
}

// Vérifier si dans les favoris
$est_favori = false;
if (isLoggedIn()) {
    $check_fav = "SELECT id_favori FROM Favoris WHERE id_utilisateur = :user_id AND id_bien = :bien_id";
    $stmt_fav = $db->prepare($check_fav);
    $stmt_fav->bindParam(':user_id', $_SESSION['user_id']);
    $stmt_fav->bindParam(':bien_id', $bien_id);
    $stmt_fav->execute();
    $est_favori = $stmt_fav->rowCount() > 0;
}

// Biens similaires
$query_similaires = "SELECT b.*, t.nom_type, q.nom_quartier, co.nom_commune, m.url_media
                     FROM Bien b
                     LEFT JOIN Type t ON b.id_type = t.id_type
                     LEFT JOIN Quartier q ON b.id_quartier = q.id_quartier
                     LEFT JOIN Commune co ON q.id_commune = co.id_commune
                     LEFT JOIN (SELECT id_bien, url_media FROM Media WHERE is_principal = 1) m ON b.id_bien = m.id_bien
                     WHERE b.id_type = :type_id 
                     AND b.id_bien != :bien_id 
                     AND b.statut = 'disponible'
                     ORDER BY RAND()
                     LIMIT 3";
$stmt_sim = $db->prepare($query_similaires);
$stmt_sim->bindParam(':type_id', $bien['id_type']);
$stmt_sim->bindParam(':bien_id', $bien_id);
$stmt_sim->execute();
$biens_similaires = $stmt_sim->fetchAll();
?>

<div class="container" style="margin-top: 2rem; margin-bottom: 4rem;">
    <!-- Breadcrumb -->
    <div style="margin-bottom: 2rem; color: var(--text-light);">
        <a href="../../index.php" style="color: var(--primary-color);">Accueil</a> /
        <a href="liste.php" style="color: var(--primary-color);">Biens</a> /
        <span><?php echo e($bien['titre']); ?></span>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 380px; gap: 2rem;">
        <!-- Contenu Principal -->
        <div>
            <!-- Galerie Photos -->
            <div
                style="background: white; border-radius: 12px; overflow: hidden; box-shadow: var(--shadow); margin-bottom: 2rem;">
                <?php if (count($medias) > 0): ?>
                    <img id="mainImage" src="<?php echo '../../' . $medias[0]['url_media']; ?>"
                        alt="<?php echo e($bien['titre']); ?>" style="width: 100%; height: 500px; object-fit: cover;">

                    <?php if (count($medias) > 1): ?>
                        <div
                            style="display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 1rem; padding: 1rem;">
                            <?php foreach ($medias as $index => $media): ?>
                                <img src="<?php echo '../../' . $media['url_media']; ?>" alt="Photo <?php echo $index + 1; ?>"
                                    onclick="document.getElementById('mainImage').src = this.src"
                                    style="width: 100%; height: 120px; object-fit: cover; cursor: pointer; border-radius: 8px; border: 2px solid transparent; transition: var(--transition);"
                                    onmouseover="this.style.borderColor='var(--primary-color)'"
                                    onmouseout="this.style.borderColor='transparent'">
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <img src="../../assets/images/placeholder.jpg" alt="Pas d'image"
                        style="width: 100%; height: 500px; object-fit: cover;">
                <?php endif; ?>
            </div>

            <!-- Informations Principales -->
            <div
                style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow); margin-bottom: 2rem;">
                <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 1rem;">
                    <div>
                        <span
                            style="background: var(--primary-color); color: white; padding: 0.25rem 1rem; border-radius: 20px; font-size: 0.9rem;">
                            <?php echo ucfirst($bien['type_transaction']); ?>
                        </span>
                        <span
                            style="background: var(--bg-light); color: var(--text-dark); padding: 0.25rem 1rem; border-radius: 20px; font-size: 0.9rem; margin-left: 0.5rem;">
                            <?php echo e($bien['nom_categorie']); ?>
                        </span>
                    </div>

                    <?php if (isLoggedIn()): ?>
                        <button onclick="toggleFavoris(<?php echo $bien_id; ?>)" class="btn btn-outline"
                            data-bien-id="<?php echo $bien_id; ?>">
                            <i class="<?php echo $est_favori ? 'fas' : 'far'; ?> fa-heart"
                                style="color: var(--danger);"></i>
                            <?php echo $est_favori ? 'Retirer des favoris' : 'Ajouter aux favoris'; ?>
                        </button>
                    <?php endif; ?>
                </div>

                <h1 style="font-size: 2rem; margin-bottom: 1rem; color: var(--text-dark);">
                    <?php echo e($bien['titre']); ?>
                </h1>

                <p style="color: var(--text-light); margin-bottom: 1rem;">
                    <i class="fas fa-map-marker-alt"></i>
                    <?php echo e($bien['nom_quartier'] . ', ' . $bien['nom_commune'] . ', ' . $bien['nom_province']); ?>
                </p>

                <div
                    style="display: flex; gap: 2rem; margin-bottom: 2rem; padding-bottom: 2rem; border-bottom: 1px solid var(--border-color);">
                    <?php if ($bien['surface']): ?>
                        <div>
                            <i class="fas fa-ruler-combined" style="color: var(--primary-color); font-size: 1.5rem;"></i>
                            <div style="margin-top: 0.5rem;">
                                <strong style="font-size: 1.2rem;"><?php echo $bien['surface']; ?> m²</strong>
                                <div style="color: var(--text-light); font-size: 0.9rem;">Surface</div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($bien['nb_chambres']): ?>
                        <div>
                            <i class="fas fa-bed" style="color: var(--primary-color); font-size: 1.5rem;"></i>
                            <div style="margin-top: 0.5rem;">
                                <strong style="font-size: 1.2rem;"><?php echo $bien['nb_chambres']; ?></strong>
                                <div style="color: var(--text-light); font-size: 0.9rem;">Chambre(s)</div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($bien['nb_salles_bain']): ?>
                        <div>
                            <i class="fas fa-bath" style="color: var(--primary-color); font-size: 1.5rem;"></i>
                            <div style="margin-top: 0.5rem;">
                                <strong style="font-size: 1.2rem;"><?php echo $bien['nb_salles_bain']; ?></strong>
                                <div style="color: var(--text-light); font-size: 0.9rem;">Salle(s) de bain</div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div>
                        <i class="fas fa-eye" style="color: var(--primary-color); font-size: 1.5rem;"></i>
                        <div style="margin-top: 0.5rem;">
                            <strong style="font-size: 1.2rem;"><?php echo $bien['vue_count']; ?></strong>
                            <div style="color: var(--text-light); font-size: 0.9rem;">Vues</div>
                        </div>
                    </div>
                </div>

                <div style="font-size: 2.5rem; font-weight: bold; color: var(--primary-color); margin-bottom: 1rem;">
                    <?php echo formatPrice($bien['prix']); ?>
                    <?php if ($bien['type_transaction'] == 'location'): ?>
                        <span style="font-size: 1.2rem; color: var(--text-light);">/mois</span>
                    <?php endif; ?>
                </div>

                <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; margin-top: 2rem;">
                    <div>
                        <strong>Type :</strong> <?php echo e($bien['nom_type']); ?>
                    </div>
                    <div>
                        <strong>État :</strong> <?php echo e($bien['etat']); ?>
                    </div>
                    <?php if ($bien['annee_construction']): ?>
                        <div>
                            <strong>Année :</strong> <?php echo $bien['annee_construction']; ?>
                        </div>
                    <?php endif; ?>
                    <div>
                        <strong>Meublé :</strong> <?php echo $bien['meuble'] ? 'Oui' : 'Non'; ?>
                    </div>
                    <?php if ($bien['immatriculation']): ?>
                        <div style="grid-column: 1 / -1;">
                            <strong>Immatriculation :</strong> <?php echo e($bien['immatriculation']); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Description -->
            <div
                style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow); margin-bottom: 2rem;">
                <h2 style="margin-bottom: 1rem; color: var(--primary-color);">
                    <i class="fas fa-align-left"></i> Description
                </h2>
                <p style="line-height: 1.8; white-space: pre-line;">
                    <?php echo e($bien['description']); ?>
                </p>
            </div>

            <!-- Avis -->
            <?php if (count($avis) > 0): ?>
                <div
                    style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow); margin-bottom: 2rem;">
                    <h2 style="margin-bottom: 1rem; color: var(--primary-color);">
                        <i class="fas fa-star"></i> Avis (<?php echo count($avis); ?>)
                        <?php if ($note_moyenne > 0): ?>
                            <span style="font-size: 1rem; color: var(--secondary-color); margin-left: 0.5rem;">
                                <?php echo number_format($note_moyenne, 1); ?>/5
                            </span>
                        <?php endif; ?>
                    </h2>

                    <?php foreach ($avis as $av): ?>
                        <div
                            style="padding: 1.5rem; border: 1px solid var(--border-color); border-radius: 8px; margin-bottom: 1rem;">
                            <div style="display: flex; gap: 1rem; align-items: start;">
                                <div
                                    style="width: 50px; height: 50px; border-radius: 50%; background: var(--primary-color); color: white; display: flex; align-items: center; justify-content: center; font-weight: bold;">
                                    <?php echo getInitials($av['nom'], $av['prenom']); ?>
                                </div>
                                <div style="flex: 1;">
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                                        <strong><?php echo e($av['prenom'] . ' ' . $av['nom']); ?></strong>
                                        <div>
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <i class="fas fa-star"
                                                    style="color: <?php echo $i <= $av['note'] ? 'var(--secondary-color)' : 'var(--border-color)'; ?>;"></i>
                                            <?php endfor; ?>
                                        </div>
                                    </div>
                                    <p style="color: var(--text-light); font-size: 0.9rem; margin-bottom: 0.5rem;">
                                        <?php echo timeAgo($av['date_avis']); ?>
                                    </p>
                                    <p><?php echo e($av['commentaire']); ?></p>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Biens Similaires -->
            <?php if (count($biens_similaires) > 0): ?>
                <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow);">
                    <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                        <i class="fas fa-th-large"></i> Biens Similaires
                    </h2>

                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 1rem;">
                        <?php foreach ($biens_similaires as $similaire): ?>
                            <div class="property-card"
                                onclick="window.location.href='detail.php?id=<?php echo $similaire['id_bien']; ?>'"
                                style="cursor: pointer;">
                                <img src="<?php echo '../../' . $similaire['url_media'] ?: '../../assets/images/placeholder.jpg'; ?>"
                                    alt="<?php echo e($similaire['titre']); ?>"
                                    style="width: 100%; height: 150px; object-fit: cover; border-radius: 8px 8px 0 0;">
                                <div style="padding: 1rem;">
                                    <h4 style="font-size: 1rem; margin-bottom: 0.5rem;"><?php echo e($similaire['titre']); ?>
                                    </h4>
                                    <p style="color: var(--text-light); font-size: 0.85rem; margin-bottom: 0.5rem;">
                                        <?php echo e($similaire['nom_quartier']); ?>
                                    </p>
                                    <p style="color: var(--primary-color); font-weight: bold;">
                                        <?php echo formatPrice($similaire['prix']); ?>
                                    </p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Sidebar Contact -->
        <div>
            <div
                style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow); position: sticky; top: 100px;">
                <h3 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                    <i class="fas fa-user-tie"></i> Contact
                </h3>

                <div style="text-align: center; margin-bottom: 1.5rem;">
                    <div
                        style="width: 80px; height: 80px; border-radius: 50%; background: var(--primary-color); color: white; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 1.5rem; margin: 0 auto 1rem;">
                        <?php echo getInitials($bien['nom'], $bien['prenom']); ?>
                    </div>
                    <h4><?php echo e($bien['prenom'] . ' ' . $bien['nom']); ?></h4>
                    <p style="color: var(--text-light); font-size: 0.9rem;">
                        <?php echo ucfirst($bien['role']); ?> Immobilier
                    </p>
                    <?php if ($bien['agent_description']): ?>
                        <p style="font-size: 0.85rem; color: var(--text-light); margin-top: 0.5rem;">
                            <?php echo e(substr($bien['agent_description'], 0, 100)); ?>...
                        </p>
                    <?php endif; ?>
                    <p style="font-size: 0.85rem; color: var(--text-light); margin-top: 0.5rem;">
                        <i class="fas fa-home"></i> <?php echo $bien['agent_biens_count']; ?> bien(s) disponible(s)
                    </p>
                </div>

                <?php if (isLoggedIn()): ?>
                    <a href="../messages/index.php?contact=<?php echo $bien['id_utilisateur']; ?>&bien=<?php echo $bien_id; ?>"
                        class="btn btn-primary"
                        style="width: 100%; margin-bottom: 0.5rem; display: block; text-align: center;">
                        <i class="fas fa-envelope"></i> Envoyer un message
                    </a>

                    <a href="../visites/index.php?bien=<?php echo $bien_id; ?>" class="btn btn-secondary"
                        style="width: 100%; display: block; text-align: center;">
                        <i class="fas fa-calendar"></i> Planifier une visite
                    </a>
                <?php else: ?>
                    <a href="../auth/login.php" class="btn btn-primary"
                        style="width: 100%; display: block; text-align: center;">
                        <i class="fas fa-sign-in-alt"></i> Connectez-vous pour contacter
                    </a>
                <?php endif; ?>

                <div style="margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid var(--border-color);">
                    <?php if ($bien['num_telephone']): ?>
                        <p style="margin-bottom: 0.5rem;">
                            <i class="fas fa-phone" style="color: var(--primary-color);"></i>
                            <a href="tel:<?php echo $bien['num_telephone']; ?>"
                                style="color: var(--text-dark); margin-left: 0.5rem;">
                                <?php echo e($bien['num_telephone']); ?>
                            </a>
                        </p>
                    <?php endif; ?>

                    <p>
                        <i class="fas fa-envelope" style="color: var(--primary-color);"></i>
                        <a href="mailto:<?php echo $bien['email']; ?>"
                            style="color: var(--text-dark); margin-left: 0.5rem;">
                            <?php echo e($bien['email']); ?>
                        </a>
                    </p>
                </div>

                <div
                    style="margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid var(--border-color); text-align: center;">
                    <p style="font-size: 0.85rem; color: var(--text-light); margin-bottom: 0.5rem;">Partager ce bien</p>
                    <div style="display: flex; gap: 0.5rem; justify-content: center;">
                        <button
                            onclick="window.open('https://www.facebook.com/sharer/sharer.php?u=' + window.location.href, '_blank')"
                            class="btn btn-outline" style="flex: 1;">
                            <i class="fab fa-facebook"></i>
                        </button>
                        <button
                            onclick="window.open('https://twitter.com/intent/tweet?url=' + window.location.href, '_blank')"
                            class="btn btn-outline" style="flex: 1;">
                            <i class="fab fa-twitter"></i>
                        </button>
                        <button onclick="window.open('https://wa.me/?text=' + window.location.href, '_blank')"
                            class="btn btn-outline" style="flex: 1;">
                            <i class="fab fa-whatsapp"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>