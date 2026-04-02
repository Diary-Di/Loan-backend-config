<?php
// ============================================================
//  api.php — API REST pour l'application Android
//  SGBD    : PostgreSQL
//  Placer ce fichier dans : C:/xampp/htdocs/pret_api/api.php
// url accesssible depuis navigateur : http://localhost/pret_api/api.php
//  URL d'accès depuis Android : http://10.0.2.2/pret_api/api.php
// ============================================================

// ---------- En-têtes CORS (nécessaires pour Android) ----------
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json; charset=UTF-8");

// Répondre immédiatement aux pré-vérifications OPTIONS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// ---------- Connexion PostgreSQL ----------
define('DB_HOST', 'localhost');
define('DB_PORT', '5432');
define('DB_NAME', 'pret_bancaire');
define('DB_USER', 'postgres');       // Modifier selon ta config
define('DB_PASS', 'mj401');       // Modifier selon ta config

function getConnection(): PDO {
    $dsn = sprintf(
        "pgsql:host=%s;port=%s;dbname=%s",
        DB_HOST, DB_PORT, DB_NAME
    );
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        return $pdo;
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
    $required = ['nom_client', 'nom_banque', 'montant', 'date_pret', 'taux_pret'];
    foreach ($required as $field) {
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

// ---------- Routeur principal ----------
$method = $_SERVER['REQUEST_METHOD'];
$pdo    = getConnection();

switch ($method) {

    // --------------------------------------------------------
    //  GET /api.php
    //  GET /api.php?num_compte=3  (un seul enregistrement)
    // --------------------------------------------------------
    case 'GET':
        if (isset($_GET['num_compte'])) {
            $stmt = $pdo->prepare(
                "SELECT * FROM Pret_bancaire WHERE num_compte = :id"
            );
            $stmt->execute([':id' => (int) $_GET['num_compte']]);
            $row = $stmt->fetch();
            if (!$row) {
                sendError(404, "Prêt introuvable");
            }
            sendJson(200, $row);
        } else {
            $stmt = $pdo->query(
                "SELECT * FROM Pret_bancaire ORDER BY date_pret DESC"
            );
            sendJson(200, $stmt->fetchAll());
        }
        break;

    // --------------------------------------------------------
    //  POST /api.php
    //  Body JSON : { nom_client, nom_banque, montant, date_pret, taux_pret }
    // --------------------------------------------------------
    case 'POST':
        $data = getBody();
        validatePret($data);

        $stmt = $pdo->prepare("
            INSERT INTO Pret_bancaire
                (nom_client, nom_banque, montant, date_pret, taux_pret)
            VALUES
                (:nom_client, :nom_banque, :montant, :date_pret, :taux_pret)
            RETURNING num_compte
        ");
        $stmt->execute([
            ':nom_client' => $data['nom_client'],
            ':nom_banque' => $data['nom_banque'],
            ':montant'    => $data['montant'],
            ':date_pret'  => $data['date_pret'],
            ':taux_pret'  => $data['taux_pret'],
        ]);
        $newId = $stmt->fetchColumn();
        sendJson(201, [
            "status"      => "created",
            "num_compte"  => $newId
        ]);
        break;

    // --------------------------------------------------------
    //  PUT /api.php
    //  Body JSON : { num_compte, nom_client, nom_banque, montant, date_pret, taux_pret }
    // --------------------------------------------------------
    case 'PUT':
        $data = getBody();
        validatePret($data, true);

        $stmt = $pdo->prepare("
            UPDATE Pret_bancaire SET
                nom_client = :nom_client,
                nom_banque = :nom_banque,
                montant    = :montant,
                date_pret  = :date_pret,
                taux_pret  = :taux_pret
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
        if ($stmt->rowCount() === 0) {
            sendError(404, "Prêt introuvable ou aucune modification");
        }
        sendJson(200, ["status" => "updated"]);
        break;

    // --------------------------------------------------------
    //  DELETE /api.php?num_compte=3
    // --------------------------------------------------------
    case 'DELETE':
        if (empty($_GET['num_compte'])) {
            sendError(400, "num_compte requis en paramètre URL");
        }
        $stmt = $pdo->prepare(
            "DELETE FROM Pret_banxaire WHERE num_compte = :id"
        );
        $stmt->execute([':id' => (int) $_GET['num_compte']]);
        if ($stmt->rowCount() === 0) {
            sendError(404, "Prêt introuvable");
        }
        sendJson(200, ["status" => "deleted"]);
        break;

    default:
        sendError(405, "Méthode non autorisée");
}