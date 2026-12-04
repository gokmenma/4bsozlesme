<?php

class DashboardController extends Controller {
    
    public function index() {
        global $db;
        $tenant_id = $_SESSION['tenant_id'] ?? 0;
        
        // 1. Toplam Personel
        $stmt = $db->prepare("SELECT COUNT(*) as total FROM personeller WHERE deleted_at IS NULL AND tenant_id = ?");
        $stmt->execute([$tenant_id]);
        $totalPersonnel = $stmt->fetch()['total'];
        
        // 2. Aktif Personeller (aktif, dilekce_alindi ve kadroya_gecmeyecek)
        $stmt = $db->prepare("
            SELECT durum, COUNT(*) as count 
            FROM personeller 
            WHERE deleted_at IS NULL AND tenant_id = ?
            GROUP BY durum
        ");
        $stmt->execute([$tenant_id]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $activeOnlyCount = 0;
        $dilekceAlindiCount = 0;
        $kadroyaGecmeyecekCount = 0;
        $kadroyaGectiCount = 0;
        $pasifCount = 0;
        
        foreach ($rows as $row) {
            if ($row['durum'] === 'aktif') {
                $activeOnlyCount = (int)$row['count'];
            } elseif ($row['durum'] === 'dilekce_alindi') {
                $dilekceAlindiCount = (int)$row['count'];
            } elseif ($row['durum'] === 'kadroya_gecmeyecek') {
                $kadroyaGecmeyecekCount = (int)$row['count'];
            } elseif ($row['durum'] === 'kadroya_gecti') {
                $kadroyaGectiCount = (int)$row['count'];
            } elseif ($row['durum'] === 'pasif') {
                $pasifCount = (int)$row['count'];
            }
        }
        
        $activePersonnel = $activeOnlyCount + $dilekceAlindiCount + $kadroyaGecmeyecekCount;
        
        // 3. Bu Ay Eklenen Personel
        $firstDayOfMonth = date('Y-m-01 00:00:00');
        $stmt = $db->prepare("SELECT COUNT(*) as total FROM personeller WHERE deleted_at IS NULL AND created_at >= ? AND tenant_id = ?");
        $stmt->execute([$firstDayOfMonth, $tenant_id]);
        $newPersonnelThisMonth = $stmt->fetch()['total'];
        
        // 4. Toplam Ücret Tanımı
        $stmt = $db->prepare("SELECT COUNT(*) as total FROM ucretler WHERE deleted_at IS NULL AND tenant_id = ?");
        $stmt->execute([$tenant_id]);
        $totalWages = $stmt->fetch()['total'];

        // Son eklenen 5 personel
        $stmt = $db->prepare("
            SELECT p.*, u.unvan 
            FROM personeller p 
            LEFT JOIN ucretler u ON p.ucret_id = u.id 
            WHERE p.deleted_at IS NULL AND p.tenant_id = ? 
            ORDER BY p.created_at DESC 
            LIMIT 5
        ");
        $stmt->execute([$tenant_id]);
        $recentPersonnel = $stmt->fetchAll();

        // Kadroya geçişi dolan, yoksa en yakın yaklaşan kayıtlar
        $stmt = $db->prepare("
            SELECT p.*, u.unvan,
                   COALESCE(izin.toplam_gun, 0) AS toplam_ucretsiz_izin_gun,
                   DATE_ADD(DATE_ADD(p.goreve_baslama_tarihi, INTERVAL 3 YEAR), INTERVAL COALESCE(izin.toplam_gun, 0) DAY) AS kadroya_gecis_tarihi
            FROM personeller p 
            LEFT JOIN ucretler u ON p.ucret_id = u.id 
            LEFT JOIN (
                SELECT personel_id, SUM(DATEDIFF(bitis_tarihi, baslangic_tarihi) + 1) AS toplam_gun
                FROM ucretsiz_izin
                WHERE deleted_at IS NULL
                GROUP BY personel_id
            ) izin ON izin.personel_id = p.id
            WHERE p.deleted_at IS NULL 
            AND p.tenant_id = ? 
            AND p.durum = 'aktif'
            AND p.goreve_baslama_tarihi IS NOT NULL
            ORDER BY (kadroya_gecis_tarihi > CURRENT_DATE) ASC,
                     CASE WHEN kadroya_gecis_tarihi <= CURRENT_DATE THEN kadroya_gecis_tarihi END DESC,
                     kadroya_gecis_tarihi ASC
            LIMIT 7
        ");
        $stmt->execute([$tenant_id]);
        $eligiblePersonnel = $stmt->fetchAll();

        // Chart verisi: Son 14 günün kayıt sayıları
        $chartData = [];
        $trMonths = [1=>'Oca',2=>'Şub',3=>'Mar',4=>'Nis',5=>'May',6=>'Haz',7=>'Tem',8=>'Ağu',9=>'Eyl',10=>'Eki',11=>'Kas',12=>'Ara'];
        for ($i = 13; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-$i days"));
            $stmt = $db->prepare("SELECT COUNT(*) as total FROM personeller WHERE deleted_at IS NULL AND DATE(created_at) = ? AND tenant_id = ?");
            $stmt->execute([$date, $tenant_id]);
            $count = $stmt->fetch()['total'];
            $chartData[] = [
                'label' => date('d', strtotime($date)) . ' ' . $trMonths[(int)date('n', strtotime($date))],
                'value' => $count
            ];
        }

        return [
            'stats' => [
                'total_personnel' => $totalPersonnel,
                'active_personnel' => $activePersonnel,
                'active_only' => $activeOnlyCount,
                'dilekce_alindi' => $dilekceAlindiCount,
                'kadroya_gecmeyecek' => $kadroyaGecmeyecekCount,
                'kadroya_gecti' => $kadroyaGectiCount,
                'pasif' => $pasifCount,
                'new_personnel_this_month' => $newPersonnelThisMonth,
                'total_wages' => $totalWages
            ],
            'recent_personnel' => $recentPersonnel,
            'eligible_personnel' => $eligiblePersonnel,
            'chart_data' => $chartData
        ];
    }
}
