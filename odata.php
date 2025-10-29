<?php
require_once 'Database.php';

function parseODataFilters($filter_string) {
    $sql_where = "";
    if (preg_match("/(.*?) eq '(.*?)'/", $filter_string, $matches)) {
        $campo = $matches[1];
        $valor = $matches[2];
        if (in_array($campo, ['nombre', 'correo', 'id'])) {
            $sql_where = " WHERE $campo = :filter_valor";
            return ['sql' => $sql_where, 'params' => [':filter_valor' => $valor]];
        }
    }
    return ['sql' => '', 'params' => []];
}

function parseODataOrderBy($orderby_string) {
    $sql_order = "";
    $partes = explode(' ', $orderby_string);
    $campo = $partes[0];
    $direccion = $partes[1] ?? 'asc';

    if (in_array($campo, ['nombre', 'correo', 'id']) && in_array(strtolower($direccion), ['asc', 'desc'])) {
        $sql_order = " ORDER BY $campo $direccion";
    }
    return $sql_order;
}

function parseODataSelect($select_string) {
    $sql_select = "*";
    $campos = explode(',', $select_string);
    $campos_seguros = [];
    foreach ($campos as $campo) {
        if (in_array(trim($campo), ['nombre', 'correo', 'id'])) {
            $campos_seguros[] = trim($campo);
        }
    }
    if (!empty($campos_seguros)) {
        $sql_select = implode(', ', $campos_seguros);
    }
    return $sql_select;
}

header("Content-Type: application/json; charset=utf-8");
$db = new Database();
$conn = $db->getConnection();

$method = $_SERVER['REQUEST_METHOD'];
$request_uri = isset($_GET['request']) ? explode('/', rtrim($_GET['request'], '/')) : [];
$resource = array_shift($request_uri);
$id = array_shift($request_uri);

$sql_select = "*";
$sql_where = "";
$sql_orderby = "";
$params = [];

if ($method == 'GET') {
    if (isset($_GET['$select'])) {
        $sql_select = parseODataSelect($_GET['$select']);
    }
    if (isset($_GET['$filter'])) {
        $filter_data = parseODataFilters($_GET['$filter']);
        $sql_where = $filter_data['sql'];
        $params = $filter_data['params'];
    }
    if (isset($_GET['$orderby'])) {
        $sql_orderby = parseODataOrderBy($_GET['$orderby']);
    }
}

$response = [];

if ($resource == 'clientes') {
    switch ($method) {
        case 'GET':
            if ($id) {
                $stmt = $conn->prepare("SELECT $sql_select FROM clientes WHERE id = :id");
                $stmt->execute(['id' => $id]);
                $response = $stmt->fetch(PDO::FETCH_ASSOC);
            } else {
                $sql = "SELECT $sql_select FROM clientes" . $sql_where . $sql_orderby;
                $stmt = $conn->prepare($sql);
                $stmt->execute($params);
                $response = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
            break;

        case 'POST':
            $data = json_decode(file_get_contents('php://input'), true);
            $sql = "INSERT INTO clientes (nombre, correo) VALUES (:nombre, :correo) RETURNING *";
            $stmt = $conn->prepare($sql);
            $stmt->execute(['nombre' => $data['nombre'], 'correo' => $data['correo']]);
            $response = $stmt->fetch(PDO::FETCH_ASSOC);
            break;

        case 'PATCH':
        case 'PUT':
            $data = json_decode(file_get_contents('php://input'), true);
            
            $stmt = $conn->prepare("SELECT * FROM clientes WHERE id = :id");
            $stmt->execute(['id' => $id]);
            $cliente = $stmt->fetch(PDO::FETCH_ASSOC);

            $nombre = $data['nombre'] ?? $cliente['nombre'];
            $correo = $data['correo'] ?? $cliente['correo'];
            
            $sql = "UPDATE clientes SET nombre = :nombre, correo = :correo WHERE id = :id RETURNING *";
            $stmt = $conn->prepare($sql);
            $stmt->execute(['id' => $id, 'nombre' => $nombre, 'correo' => $correo]);
            $response = $stmt->fetch(PDO::FETCH_ASSOC);
            break;

        case 'DELETE':
            $sql = "DELETE FROM clientes WHERE id = :id";
            $stmt = $conn->prepare($sql);
            $stmt->execute(['id' => $id]);
            $response = ['mensaje' => "Cliente con ID $id eliminado"];
            break;
            
        default:
            $response = ['error' => 'Método HTTP no soportado'];
            http_response_code(405);
            break;
    }
} else {
    $response = ['error' => 'Endpoint no encontrado'];
    http_response_code(404);
}

$json_response = json_encode($response, JSON_PRETTY_PRINT);

if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Error al codificar JSON',
        'codigo' => json_last_error()
    ]);
} else {
    echo $json_response;
}
?>

