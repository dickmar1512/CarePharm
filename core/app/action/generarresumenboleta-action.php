<?php
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

try {
    $rawInput = file_get_contents('php://input');
    $payload = json_decode($rawInput, true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }

    $items = $payload['items'] ?? [];
    if (is_string($items)) {
        $items = json_decode($items, true) ?: [];
    }

    $resultado = ResumenBoletaData::generarArchivosResumen($items, $_SESSION['user_id']);

    echo json_encode([
        'success' => true,
        'resumen' => $resultado,
        'message' => 'Archivos planos (.rdi y .trd) generados correctamente en sfs/DATA/. Ahora puede generar el XML y enviarlo desde el Facturador SUNAT (SFS).'
    ]);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
exit;
