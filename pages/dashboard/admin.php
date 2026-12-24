<?php
$page_title = "Administration";
require_once '../../includes/header.php';

if (!isLoggedIn() || !hasRole('admin')) {
    setFlash('danger', 'Accès non autorisé');
    redirect('/pages/auth/login.php');
}

$database = new Database();
$db = $database->getConnection();

// Statistiques Globales
$stats_query = "SELECT 
    (SELECT COUNT(*) FROM Utilisateur) as total_users,
    (SELECT COUNT(*) FROM Utilisateur WHERE role = 'agent') as total_agents,
    (SELECT COUNT(*) FROM Utilisateur WHERE role = 'client') as total_clients,
    (SELECT COUNT(*) FROM Utilisateur WHERE verified = 0) as users_non_verifies,
    (SELECT COUNT(*) FROM Bien) as total_biens,
    (SELECT COUNT(*) FROM Bien WHERE statut = 'disponible') as biens_disponibles,
    (SELECT COUNT(*) FROM Bien WHERE statut = 'vendu') as biens_vendus,
    (SELECT COUNT(*) FROM Bien WHERE statut = 'loué') as biens_loues,
    (SELECT COUNT(*) FROM Transaction) as total_transactions,
    (SELECT COUNT(*) FROM Transaction WHERE statut = 'finalisée') as transactions_finalisees,
    (SELECT SUM(prix_final) FROM Transaction WHERE statut = 'finalisée') as revenue_total,
    (SELECT SUM(commission) FROM Transaction WHERE statut = 'finalisée') as commission_totale,
    (SELECT COUNT(*) FROM Visite) as total_visites,
    (SELECT COUNT(*) FROM Avis WHERE approuve = 0) as avis_en_attente";
$stmt_stats = $db->prepare($stats_query);
$stmt_stats->execute();
$stats = $stmt_stats->fetch();

// Activité Récente
$activity_query = "(SELECT 'user' as type, CONCAT(prenom, ' ', nom) as titre, date_inscription as date, 'Nouvel utilisateur' as action
                   FROM Utilisateur
                   ORDER BY date_inscription DESC
                   LIMIT 3)
                   UNION ALL
                   (SELECT 'bien' as type, titre, date_creation as date, 'Nouveau bien publié' as action
                   FROM Bien
                   ORDER BY date_creation DESC
                   LIMIT 3)
                   UNION ALL
                   (SELECT 'transaction' as type, CONCAT('Transaction #', id_transaction) as titre, created_at as date, 'Nouvelle transaction' as action
                   FROM Transaction
                   ORDER BY created_at DESC
                   LIMIT 3)
                   ORDER BY date DESC
                   LIMIT 10";
$stmt_activity = $db->prepare($activity_query);
$stmt_activity->execute();
$activities = $stmt_activity->fetchAll();

// Utilisateurs récents
$users_query = "SELECT * FROM Utilisateur ORDER BY date_inscription DESC LIMIT 5";
$stmt_users = $db->prepare($users_query);
$stmt_users->execute();
$recent_users = $stmt_users->fetchAll();

// Biens récents
$biens_query = "SELECT b.*, u.prenom, u.nom, t.nom_type 
                FROM Bien b
                JOIN Utilisateur u ON b.id_utilisateur = u.id_utilisateur
                LEFT JOIN Type t ON b.id_type = t.id_type
                ORDER BY b.date_creation DESC 
                LIMIT 5";
$stmt_biens = $db->prepare($biens_query);
$stmt_biens->execute();
$recent_biens = $stmt_biens->fetchAll();

// Avis en attente de modération
$avis_query = "SELECT a.*, u.prenom, u.nom, b.titre as bien_titre
               FROM Avis a
               JOIN Utilisateur u ON a.id_utilisateur = u.id_utilisateur
               LEFT JOIN Bien b ON a.id_bien = b.id_bien
               WHERE a.approuve = 0
               ORDER BY a.date_avis DESC
               LIMIT 5";
$stmt_avis = $db->prepare($avis_query);
$stmt_avis->execute();
$avis_pending = $stmt_avis->fetchAll();
?>

<div class="container" style="margin-top: 2rem; margin-bottom: 4rem;">
    <!-- En-tête Admin -->
    <div style="background: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%);
                color: white; padding: 2rem; border-radius: 12px; margin-bottom: 2rem;">
        <h1 style="margin-bottom: 0.5rem;">
            <i class="fas fa-shield-alt"></i> Panneau d'Administration
        </h1>
        <p style="opacity: 0.9;">Vue d'ensemble de la plateforme IMMOCITY</p>
    </div>

    <!-- Statistiques Principales -->
    <div
        style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Utilisateurs</p>
                    <h2 style="font-size: 2rem; color: var(--primary-color);"><?php echo $stats['total_users']; ?></h2>
                    <p style="font-size: 0.85rem; color: var(--text-light);">
                        <i class="fas fa-user-tie"></i> <?php echo $stats['total_agents']; ?> agents |
                        <i class="fas fa-user"></i> <?php echo $stats['total_clients']; ?> clients
                    </p>
                </div>
                <i class="fas fa-users" style="font-size: 3rem; color: var(--primary-color); opacity: 0.2;"></i>
            </div>
        </div>

        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Biens</p>
                    <h2 style="font-size: 2rem; color: var(--success);"><?php echo $stats['total_biens']; ?></h2>
                    <p style="font-size: 0.85rem; color: var(--text-light);">
                        <?php echo $stats['biens_disponibles']; ?> disponibles
                    </p>
                </div>
                <i class="fas fa-home" style="font-size: 3rem; color: var(--success); opacity: 0.2;"></i>
            </div>
        </div>

        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Transactions</p>
                    <h2 style="font-size: 2rem; color: var(--info);"><?php echo $stats['total_transactions']; ?></h2>
                    <p style="font-size: 0.85rem; color: var(--text-light);">
                        <?php echo $stats['transactions_finalisees']; ?> finalisées
                    </p>
                </div>
                <i class="fas fa-handshake" style="font-size: 3rem; color: var(--info); opacity: 0.2;"></i>
            </div>
        </div>

        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Revenu Total</p>
                    <h2 style="font-size: 1.5rem; color: var(--warning);">
                        <?php echo formatPrice($stats['revenue_total'] ?: 0); ?>
                    </h2>
                    <p style="font-size: 0.85rem; color: var(--text-light);">
                        Commission: <?php echo formatPrice($stats['commission_totale'] ?: 0); ?>
                    </p>
                </div>
                <i class="fas fa-coins" style="font-size: 3rem; color: var(--warning); opacity: 0.2;"></i>
            </div>
        </div>

        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Visites</p>
                    <h2 style="font-size: 2rem; color: var(--success);"><?php echo $stats['total_visites']; ?></h2>
                </div>
                <i class="fas fa-calendar-check" style="font-size: 3rem; color: var(--success); opacity: 0.2;"></i>
            </div>
        </div>

        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Avis en attente</p>
                    <h2 style="font-size: 2rem; color: var(--danger);"><?php echo $stats['avis_en_attente']; ?></h2>
                </div>
                <i class="fas fa-star" style="font-size: 3rem; color: var(--danger); opacity: 0.2;"></i>
            </div>
        </div>
    </div>

    <!-- Actions Rapides -->
    <div
        style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow); margin-bottom: 2rem;">
        <h3 style="margin-bottom: 1rem; color: var(--primary-color);">
            <i class="fas fa-bolt"></i> Actions Rapides
        </h3>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
            <a href="../profil/index.php" class="btn btn-primary" style="text-align: center;">
                <i class="fas fa-user-edit"></i> Mon profil
            </a>
            <a href="../admin/user.php" class="btn btn-primary" style="text-align: center;">
                <i class="fas fa-users"></i> Gérer les utilisateurs
            </a>
            <a href="../biens/mes-biens.php" class="btn btn-primary" style="text-align: center;">
                <i class="fas fa-home"></i> Gérer les biens
            </a>
            <a href="../admin/moderation.php" class="btn btn-primary" style="text-align: center;">
                <i class="fas fa-flag"></i> Modération (<?php echo $stats['avis_en_attente']; ?>)
            </a>
            <a href="../admin/statistiques.php" class="btn btn-primary" style="text-align: center;">
                <i class="fas fa-chart-line"></i> Statistiques avancées
            </a>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 2rem;">
        <!-- Activité Récente -->
        <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow);">
            <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                <i class="fas fa-clock"></i> Activité Récente
            </h2>

            <?php foreach ($activities as $activity): ?>
                <div
                    style="padding: 1rem; border-left: 3px solid var(--primary-color); background: var(--bg-light); border-radius: 8px; margin-bottom: 1rem;">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                        <strong><?php echo e($activity['action']); ?></strong>
                        <span style="font-size: 0.85rem; color: var(--text-light);">
                            <?php echo timeAgo($activity['date']); ?>
                        </span>
                    </div>
                    <p style="color: var(--text-light); font-size: 0.9rem;">
                        <?php echo e($activity['titre']); ?>
                    </p>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Utilisateurs Récents -->
        <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow);">
            <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                <i class="fas fa-user-plus"></i> Utilisateurs Récents
            </h2>

            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="background: var(--bg-light); border-bottom: 2px solid var(--border-color);">
                            <th style="padding: 0.75rem; text-align: left;">Nom</th>
                            <th style="padding: 0.75rem; text-align: left;">Rôle</th>
                            <th style="padding: 0.75rem; text-align: center;">Statut</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_users as $user): ?>
                            <tr style="border-bottom: 1px solid var(--border-color);">
                                <td style="padding: 0.75rem;">
                                    <strong><?php echo e($user['prenom'] . ' ' . $user['nom']); ?></strong><br>
                                    <small style="color: var(--text-light);"><?php echo e($user['email']); ?></small>
                                </td>
                                <td style="padding: 0.75rem;">
                                    <span
                                        style="background: var(--bg-light); padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.8rem;">
                                        <?php echo ucfirst($user['role']); ?>
                                    </span>
                                </td>
                                <td style="padding: 0.75rem; text-align: center;">
                                    <?php if ($user['verified']): ?>
                                        <i class="fas fa-check-circle" style="color: var(--success);"></i>
                                    <?php else: ?>
                                        <i class="fas fa-clock" style="color: var(--warning);"></i>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Biens Récents -->
    <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow); margin-top: 2rem;">
        <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
            <i class="fas fa-home"></i> Biens Récemment Publiés
        </h2>

        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: var(--bg-light); border-bottom: 2px solid var(--border-color);">
                        <th style="padding: 1rem; text-align: left;">Titre</th>
                        <th style="padding: 1rem; text-align: left;">Type</th>
                        <th style="padding: 1rem; text-align: left;">Prix</th>
                        <th style="padding: 1rem; text-align: left;">Propriétaire</th>
                        <th style="padding: 1rem; text-align: center;">Statut</th>
                        <th style="padding: 1rem; text-align: center;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_biens as $bien): ?>
                        <tr style="border-bottom: 1px solid var(--border-color);">
                            <td style="padding: 1rem;">
                                <a href="../biens/detail.php?id=<?php echo $bien['id_bien']; ?>"
                                    style="color: var(--text-dark);">
                                    <strong><?php echo e($bien['titre']); ?></strong>
                                </a>
                            </td>
                            <td style="padding: 1rem;">
                                <?php echo e($bien['nom_type']); ?>
                            </td>
                            <td style="padding: 1rem;">
                                <strong
                                    style="color: var(--primary-color);"><?php echo formatPrice($bien['prix']); ?></strong>
                            </td>
                            <td style="padding: 1rem;">
                                <?php echo e($bien['prenom'] . ' ' . $bien['nom']); ?>
                            </td>
                            <td style="padding: 1rem; text-align: center;">
                                <span style="padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.8rem;
                                             background: <?php echo $bien['statut'] == 'disponible' ? 'var(--success)' : 'var(--text-light)'; ?>; 
                                             color: white;">
                                    <?php echo ucfirst($bien['statut']); ?>
                                </span>
                            </td>
                            <td style="padding: 1rem; text-align: center;">
                                <a href="../biens/detail.php?id=<?php echo $bien['id_bien']; ?>" class="btn btn-outline"
                                    style="padding: 0.5rem 1rem; font-size: 0.85rem;">
                                    <i class="fas fa-eye"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Avis en Attente de Modération -->
    <?php if (count($avis_pending) > 0): ?>
        <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow); margin-top: 2rem;">
            <h2 style="margin-bottom: 1.5rem; color: var(--danger);">
                <i class="fas fa-star"></i> Avis en Attente de Modération
            </h2>

            <?php foreach ($avis_pending as $avis): ?>
                <div style="padding: 1.5rem; border: 1px solid var(--border-color); border-radius: 8px; margin-bottom: 1rem;">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 1rem;">
                        <div>
                            <strong><?php echo e($avis['prenom'] . ' ' . $avis['nom']); ?></strong>
                            <div style="margin-top: 0.5rem;">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <i class="fas fa-star"
                                        style="color: <?php echo $i <= $avis['note'] ? 'var(--secondary-color)' : 'var(--border-color)'; ?>;"></i>
                                <?php endfor; ?>
                            </div>
                        </div>
                        <span style="color: var(--text-light); font-size: 0.9rem;">
                            <?php echo timeAgo($avis['date_avis']); ?>
                        </span>
                    </div>

                    <?php if ($avis['bien_titre']): ?>
                        <p style="color: var(--text-light); font-size: 0.9rem; margin-bottom: 0.5rem;">
                            <strong>Bien:</strong> <?php echo e($avis['bien_titre']); ?>
                        </p>
                    <?php endif; ?>

                    <p style="margin-bottom: 1rem;"><?php echo e($avis['commentaire']); ?></p>

                    <div style="display: flex; gap: 0.5rem;">
                        <form method="POST" action="moderation.php" style="display: inline;">
                            <input type="hidden" name="avis_id" value="<?php echo $avis['id_avis']; ?>">
                            <input type="hidden" name="action" value="approve">
                            <button type="submit" class="btn btn-success" style="padding: 0.5rem 1rem; font-size: 0.85rem;">
                                <i class="fas fa-check"></i> Approuver
                            </button>
                        </form>
                        <form method="POST" action="moderation.php" style="display: inline;">
                            <input type="hidden" name="avis_id" value="<?php echo $avis['id_avis']; ?>">
                            <input type="hidden" name="action" value="reject">
                            <button type="submit" class="btn btn-danger" style="padding: 0.5rem 1rem; font-size: 0.85rem;">
                                <i class="fas fa-times"></i> Rejeter
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once '../../includes/footer.php'; ?>