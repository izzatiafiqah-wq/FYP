<?php
session_start();
require_once 'db.php';

// Check if user is admin
if (empty($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

if (!isset($_GET['competition_id'])) {
    echo '<div class="message error">No competition ID provided</div>';
    exit;
}

$competition_id = $_GET['competition_id'];

try {
    $pdo = getDBConnection();
    
    // Get competition details
    $stmt = $pdo->prepare("SELECT * FROM schedules WHERE id = ?");
    $stmt->execute([$competition_id]);
    $competition = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$competition) {
        echo '<div class="message error">Competition not found</div>';
        exit;
    }
    
    // Get registrations with payment status
    $stmt = $pdo->prepare("
        SELECT 
            cr.*,
            u.full_name,
            u.ic_number,
            u.phone,
            u.email,
            (SELECT COUNT(*) FROM payments p WHERE p.user_id = u.id AND p.competition_id = cr.competition_id AND p.status = 'completed') as payment_completed
        FROM competition_registrations cr
        JOIN users u ON cr.athlete_id = u.id
        WHERE cr.competition_id = ?
        ORDER BY cr.registration_date DESC
    ");
    $stmt->execute([$competition_id]);
    $registrations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo '<div class="card-header">';
    echo '<h3 class="card-title">';
    echo '<i class="fas fa-users"></i> Registrations for: ' . htmlspecialchars($competition['title']);
    echo '</h3>';
    echo '<span style="color: var(--text-light);">' . count($registrations) . ' registrations</span>';
    echo '</div>';
    
    if (empty($registrations)) {
        echo '<div class="no-registrations">';
        echo '<i class="fas fa-users-slash"></i>';
        echo '<h3>No Registrations Yet</h3>';
        echo '<p>No athletes have registered for this competition yet.</p>';
        echo '</div>';
    } else {
        foreach ($registrations as $registration) {
            echo '<div class="registration-item">';
            echo '<div class="registration-header">';
            echo '<div class="athlete-info">';
            echo '<div class="athlete-name">' . htmlspecialchars($registration['full_name']) . '</div>';
            echo '<div class="athlete-details">';
            echo 'IC: ' . htmlspecialchars($registration['ic_number']) . ' | ';
            echo 'Phone: ' . htmlspecialchars($registration['phone']) . ' | ';
            echo 'Email: ' . htmlspecialchars($registration['email']);
            echo '</div>';
            echo '</div>';
            echo '<div>';
            echo '<span class="registration-status status-' . $registration['status'] . '">';
            echo '<i class="fas fa-' . ($registration['status'] === 'approved' ? 'check' : ($registration['status'] === 'rejected' ? 'times' : 'clock')) . '"></i> ';
            echo ucfirst($registration['status']);
            echo '</span>';
            echo '<span class="payment-status ' . ($registration['payment_completed'] ? 'payment-completed' : 'payment-pending') . '">';
            echo '<i class="fas fa-' . ($registration['payment_completed'] ? 'check' : 'clock') . '"></i> ';
            echo $registration['payment_completed'] ? 'Paid' : 'Pending Payment';
            echo '</span>';
            echo '</div>';
            echo '</div>';
            
            echo '<div class="registration-details">';
            echo '<div class="detail-item">';
            echo '<span class="detail-label">Weight Category</span>';
            echo '<span class="detail-value">' . htmlspecialchars($registration['weight_category']) . '</span>';
            echo '</div>';
            echo '<div class="detail-item">';
            echo '<span class="detail-label">Class Category</span>';
            echo '<span class="detail-value">' . htmlspecialchars($registration['class_category']) . '</span>';
            echo '</div>';
            echo '<div class="detail-item">';
            echo '<span class="detail-label">Registration Date</span>';
            echo '<span class="detail-value">' . date('F j, Y g:i A', strtotime($registration['registration_date'])) . '</span>';
            echo '</div>';
            if (!empty($registration['notes'])) {
                echo '<div class="detail-item" style="grid-column: 1 / -1;">';
                echo '<span class="detail-label">Notes</span>';
                echo '<span class="detail-value">' . htmlspecialchars($registration['notes']) . '</span>';
                echo '</div>';
            }
            echo '</div>';
            
            echo '<div class="registration-actions">';
            if ($registration['status'] !== 'approved') {
                echo '<button class="btn btn-success btn-xs" onclick="updateRegistrationStatus(' . $registration['id'] . ', \'approved\')">';
                echo '<i class="fas fa-check"></i> Approve';
                echo '</button>';
            }
            if ($registration['status'] !== 'rejected') {
                echo '<button class="btn btn-danger btn-xs" onclick="updateRegistrationStatus(' . $registration['id'] . ', \'rejected\')">';
                echo '<i class="fas fa-times"></i> Reject';
                echo '</button>';
            }
            if ($registration['status'] !== 'registered') {
                echo '<button class="btn btn-warning btn-xs" onclick="updateRegistrationStatus(' . $registration['id'] . ', \'registered\')">';
                echo '<i class="fas fa-clock"></i> Set Pending';
                echo '</button>';
            }
            echo '</div>';
            
            echo '</div>';
        }
    }
    
} catch (Exception $e) {
    echo '<div class="message error">Error loading registrations: ' . htmlspecialchars($e->getMessage()) . '</div>';
}
?>