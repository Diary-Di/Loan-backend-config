<?php
// ============================================================
//  api.php — API REST pour l'application Android
//  SGBD    : PostgreSQL
//  Placer ce fichier dans : C:/xampp/htdocs/pret_api/api.php
//  URL d'accès depuis Android : http://10.0.2.2/pret_api/api.php
// ============================================================

// ---------- Chargement de la configuration ----------
$config_file = __DIR__ . '/config.php';
if (!file_exists($config_file)) {
    http_response_code(500);
    echo json_encode(["error" => "config.php introuvable. Copie config.example.php en config.php et remplis tes identifiants."]);
    exit();
}
require_once $config_file;

// ---------- En-têtes CORS (nécessaires pour Android) ----------
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// ---------- Connexion PostgreSQL ----------
function getConnection(): PDO {
    $dsn = sprintf("pgsql:host=%s;port=%s;dbname=%s", DB_HOST, DB_PORT, DB_NAME);
    try {
        return new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (PDOException $e) {
        sendError(500, "Connexion impossible : " . $e->getMessage());
        exit();
    }
}

// ---------- Fonctions utilitaires ----------
function sendJson(int $code, $data): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit();
}

function sendError(int $code, string $message): void {
    sendJson($code, ["error" => $message]);
}

function getBody(): array {
    $raw = file_get_contents("php://input");
    $data = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        sendError(400, "Corps JSON invalide");
    }
    return $data ?? [];
}

function validatePret(array $data, bool $requireId = false): void {
    if ($requireId && empty($data['num_compte'])) {
        sendError(400, "num_compte requis");
    }
    foreach (['nom_client', 'nom_banque', 'montant', 'date_pret', 'taux_pret'] as $field) {
        if (!isset($data[$field]) || $data[$field] === '') {
            sendError(400, "Champ manquant : $field");
        }
    }
    if (!is_numeric($data['montant']) || $data['montant'] <= 0) {
        sendError(400, "montant doit être un nombre positif");
    }
    if (!is_numeric($data['taux_pret']) || $data['taux_pret'] < 0) {
        sendError(400, "taux_pret doit être >= 0 (ex: 0.12 pour 12%)");
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['date_pret'])) {
        sendError(400, "date_pret doit être au format YYYY-MM-DD");
    }
}

// ---------- Routeur ----------
$method = $_SERVER['REQUEST_METHOD'];
$pdo    = getConnection();

switch ($method) {

    case 'GET':
        if (isset($_GET['num_compte'])) {
            $stmt = $pdo->prepare("SELECT * FROM Pret_bancaire WHERE num_compte = :id");
            $stmt->execute([':id' => (int) $_GET['num_compte']]);
            $row = $stmt->fetch();
            if (!$row) sendError(404, "Prêt introuvable");
            sendJson(200, $row);
        } else {
            $stmt = $pdo->query("SELECT * FROM Pret_bancaire ORDER BY date_pret DESC");
            sendJson(200, $stmt->fetchAll());
        }
        break;

    case 'POST':
        $data = getBody();
        validatePret($data);
        $stmt = $pdo->prepare("
            INSERT INTO Pret_bancaire (nom_client, nom_banque, montant, date_pret, taux_pret)
            VALUES (:nom_client, :nom_banque, :montant, :date_pret, :taux_pret)
            RETURNING num_compte
        ");
        $stmt->execute([
            ':nom_client' => $data['nom_client'],
            ':nom_banque' => $data['nom_banque'],
            ':montant'    => $data['montant'],
            ':date_pret'  => $data['date_pret'],
            ':taux_pret'  => $data['taux_pret'],
        ]);
        sendJson(201, ["status" => "created", "num_compte" => $stmt->fetchColumn()]);
        break;

    case 'PUT':
        $data = getBody();
        validatePret($data, true);
        $stmt = $pdo->prepare("
            UPDATE Pret_bancaire SET
                nom_client = :nom_client, nom_banque = :nom_banque,
                montant = :montant, date_pret = :date_pret, taux_pret = :taux_pret
            WHERE num_compte = :id
        ");
        $stmt->execute([
            ':nom_client' => $data['nom_client'],
            ':nom_banque' => $data['nom_banque'],
            ':montant'    => $data['montant'],
            ':date_pret'  => $data['date_pret'],
            ':taux_pret'  => $data['taux_pret'],
            ':id'         => (int) $data['num_compte'],
        ]);
        if ($stmt->rowCount() === 0) sendError(404, "Prêt introuvable ou aucune modification");
        sendJson(200, ["status" => "updated"]);
        break;

    case 'DELETE':
        if (empty($_GET['num_compte'])) sendError(400, "num_compte requis en paramètre URL");
        $stmt = $pdo->prepare("DELETE FROM Pret_bancaire WHERE num_compte = :id");
        $stmt->execute([':id' => (int) $_GET['num_compte']]);
        if ($stmt->rowCount() === 0) sendError(404, "Prêt introuvable");
        sendJson(200, ["status" => "deleted"]);
        break;

    default:
        sendError(405, "Méthode non autorisée");
}