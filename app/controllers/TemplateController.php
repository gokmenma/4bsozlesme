<?php

class TemplateController extends Controller {

    public function index() {
        $templateModel = $this->model('Template');
        $templates = $templateModel->getAllByTenant();

        $template = null;
        $requestedId = (int)($_GET['id'] ?? 0);
        if ($requestedId > 0) {
            $template = $templateModel->findForTenant($requestedId);
        }
        if (!$template) {
            $template = $templateModel->getLatest();
        }

        return [
            'template' => $template,
            'templates' => $templates,
            'defaultTemplate' => $templateModel->getDefaultTemplate()
        ];
    }

    private function respond(array $payload, int $status = 200) {
        if (ob_get_level()) ob_end_clean();
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }

    private function guard() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->respond(['success' => false, 'message' => 'Geçersiz istek metodu.'], 405);
        }

        $rolePermModel = new RolePermission();
        $allowed = $rolePermModel->hasAccess(
            $_SESSION['role_id'] ?? null,
            '/sozlesme-taslagi',
            $_SESSION['role'] ?? ''
        );
        if (!$allowed || empty($_SESSION['tenant_id'])) {
            $this->respond(['success' => false, 'message' => 'Bu işlem için yetkiniz bulunmamaktadır.'], 403);
        }
    }

    private function log(string $action, string $description) {
        $activityLog = new ActivityLog();
        $activityLog->log($action, $description);
    }

    public function save() {
        $this->guard();

        try {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $content = $_POST['content'] ?? '';
            $has_border = isset($_POST['has_border']) ? (int)$_POST['has_border'] : 0;

            if ($name === '') {
                $name = 'Hizmet Sözleşmesi Şablonu';
            }
            $name = mb_substr($name, 0, 255);

            if (empty($content)) {
                $this->respond(['success' => false, 'message' => 'İçerik boş olamaz.']);
            }

            $templateModel = $this->model('Template');
            $savedId = $templateModel->saveTemplate($name, $content, $has_border, null, $id ?: null);

            if (!$savedId) {
                $this->respond(['success' => false, 'message' => 'Taslak bulunamadı veya kaydedilemedi.']);
            }

            $this->log($id ? 'sozlesme_taslak_guncelle' : 'sozlesme_taslak_olustur', 'Sözleşme taslağı: ' . $name . ' (#' . $savedId . ')');

            $this->respond([
                'success' => true,
                'message' => $id ? 'Taslak başarıyla kaydedildi.' : 'Yeni taslak oluşturuldu.',
                'id' => $savedId,
                'created' => !$id
            ]);
        } catch (Exception $e) {
            error_log('Template save error: ' . $e->getMessage());
            $this->respond(['success' => false, 'message' => 'Taslak kaydedilirken bir hata oluştu.']);
        }
    }

    public function activate() {
        $this->guard();

        try {
            $id = (int)($_POST['id'] ?? 0);
            $templateModel = $this->model('Template');

            if ($id <= 0 || !$templateModel->setActive($id)) {
                $this->respond(['success' => false, 'message' => 'Taslak bulunamadı.']);
            }

            $this->log('sozlesme_taslak_aktif', 'Sözleşmelerde kullanılacak taslak seçildi (#' . $id . ')');
            $this->respond(['success' => true, 'message' => 'Bu taslak artık sözleşmelerde kullanılacak.']);
        } catch (Exception $e) {
            error_log('Template activate error: ' . $e->getMessage());
            $this->respond(['success' => false, 'message' => 'İşlem sırasında bir hata oluştu.']);
        }
    }

    public function delete() {
        $this->guard();

        try {
            $id = (int)($_POST['id'] ?? 0);
            $templateModel = $this->model('Template');

            $all = $templateModel->getAllByTenant();
            if (count($all) <= 1) {
                $this->respond(['success' => false, 'message' => 'Son taslak silinemez.']);
            }

            if ($id <= 0 || !$templateModel->deleteTemplate($id)) {
                $this->respond(['success' => false, 'message' => 'Taslak bulunamadı.']);
            }

            $this->log('sozlesme_taslak_sil', 'Sözleşme taslağı silindi (#' . $id . ')');
            $this->respond(['success' => true, 'message' => 'Taslak silindi.']);
        } catch (Exception $e) {
            error_log('Template delete error: ' . $e->getMessage());
            $this->respond(['success' => false, 'message' => 'Silme sırasında bir hata oluştu.']);
        }
    }
}
