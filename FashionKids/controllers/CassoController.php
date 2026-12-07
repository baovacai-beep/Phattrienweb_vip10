
<?php

require_once __DIR__ . '/../core/Env.php';
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../services/CassoService.php';

class CassoController
{
    public function webhook(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            return;
        }

        // Token phai duoc cau hinh qua bien moi truong / .env, khong hardcode vao ma nguon.
        $secret = Env::get('CASSO_SECURE_TOKEN');
        $receivedToken = (string)($_SERVER['HTTP_SECURE_TOKEN'] ?? $_SERVER['HTTP_X_SECURE_TOKEN'] ?? '');

        if ($secret === '' || $receivedToken === '' || !hash_equals($secret, $receivedToken)) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            return;
        }

        $payload = json_decode((string)file_get_contents('php://input'), true);

        if (!is_array($payload) || empty($payload)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid JSON']);
            return;
        }

        if (isset($payload['error']) && (int)$payload['error'] !== 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid webhook error status']);
            return;
        }

        // Ho tro payload dang data (Casso v1/v2) hoac mot giao dich don.
        if (array_key_exists('data', $payload)) {
            $transactions = $payload['data'];
        } else {
            $transactions = [$payload];
        }

        if (!is_array($transactions) || empty($transactions) || !array_is_list($transactions)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid transaction data']);
            return;
        }

        $db = null;
        $startedTx = false;

        try {
            $db = Database::getInstance();
            if (!$db->inTransaction()) {
                $db->beginTransaction();
                $startedTx = true;
            }

            $service = new CassoService($db);
            $results = [];

            foreach ($transactions as $transaction) {
                if (!is_array($transaction)) {
                    throw new InvalidArgumentException('Invalid transaction item');
                }

                $results[] = $service->processTransaction($transaction);
            }

            if ($startedTx && $db->inTransaction()) {
                $db->commit();
            }

            echo json_encode([
                'success' => true,
                'results' => $results
            ]);

        } catch (Throwable $e) {
            if ($startedTx && $db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }

            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => $e->getMessage()
            ]);
        }
    }
}
