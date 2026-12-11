<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Repo;

/** 자원관리 대장의 필드 정의. 폼/목록/상세/검증/이력이 모두 이 정의를 기준으로 동작한다. */
final class AssetSchema
{
    /** 라벨 키 기본값은 `asset.f.<k>`. t: s 한 줄, a 여러 줄, i 정수, d 소수, dt 날짜, c 공통코드(g), u 사용자, p 부서, b 예/아니오, sw 소프트웨어, host 가상화 호스트 */
    private static function f(string $k, string $t, string $sec, array $o = []): array
    {
        return ['k' => $k, 't' => $t, 'sec' => $sec] + $o;
    }

    /** @return array<string,array<string,mixed>> */
    public static function entities(): array
    {
        static $e = null;
        return $e ??= [
            'server' => [
                'table' => 'asset_server', 'pk' => 'server_id', 'path' => 'servers', 'owner' => 'SERVER', 'name' => 'server_nm',
                'sections' => ['basic', 'virt', 'place', 'spec', 'ops', 'eos', 'maint', 'note'],
                'fields' => [
                    self::f('asset_no', 's', 'basic', ['req' => 1, 'max' => 50, 'w' => 3]),
                    self::f('server_nm', 's', 'basic', ['req' => 1, 'max' => 100, 'w' => 5]),
                    self::f('category_cd', 'c', 'basic', ['req' => 1, 'g' => 'ASSET_CATEGORY', 'w' => 2]),
                    self::f('status_cd', 'c', 'basic', ['req' => 1, 'g' => 'ASSET_STATUS', 'w' => 2]),
                    self::f('form_cd', 'c', 'basic', ['req' => 1, 'g' => 'ASSET_FORM', 'w' => 3]),
                    self::f('location_cd', 'c', 'basic', ['req' => 1, 'g' => 'ASSET_LOCATION', 'w' => 3]),
                    self::f('usage_cd', 'c', 'basic', ['g' => 'ASSET_USAGE', 'w' => 3]),
                    self::f('crit_cd', 'c', 'basic', ['g' => 'ASSET_CRIT', 'w' => 3]),
                    self::f('virt_host_yn', 'b', 'virt', ['w' => 3, 'show' => 'onprem_physical']),
                    self::f('host_id', 'host', 'virt', ['w' => 5, 'show' => 'onprem_virtual']),
                    self::f('virt_platform_cd', 'c', 'virt', ['g' => 'ASSET_VIRT_PLATFORM', 'w' => 4]),
                    self::f('vm_name', 's', 'virt', ['max' => 100, 'w' => 4, 'show' => 'virtual']),
                    self::f('vm_uid', 's', 'virt', ['max' => 100, 'w' => 4, 'show' => 'virtual']),
                    self::f('cluster_name', 's', 'virt', ['max' => 100, 'w' => 4]),
                    self::f('site_nm', 's', 'place', ['max' => 100, 'w' => 4, 'show' => 'onprem_physical']),
                    self::f('rack_pos', 's', 'place', ['max' => 100, 'w' => 4, 'show' => 'onprem_physical']),
                    self::f('cloud_provider', 's', 'place', ['max' => 100, 'w' => 4, 'show' => 'cloud']),
                    self::f('cloud_region', 's', 'place', ['max' => 100, 'w' => 4, 'show' => 'cloud']),
                    self::f('instance_type', 's', 'place', ['max' => 100, 'w' => 4, 'show' => 'cloud']),
                    self::f('maker', 's', 'spec', ['max' => 100, 'w' => 3, 'show' => 'physical']),
                    self::f('model', 's', 'spec', ['max' => 100, 'w' => 3, 'show' => 'physical']),
                    self::f('serial_no', 's', 'spec', ['max' => 100, 'w' => 3, 'show' => 'physical']),
                    self::f('os_nm', 's', 'spec', ['max' => 100, 'w' => 3]),
                    self::f('cpu_cores', 'i', 'spec', ['w' => 3]),
                    self::f('mem_gb', 'd', 'spec', ['w' => 3]),
                    self::f('disk_gb', 'd', 'spec', ['w' => 3]),
                    self::f('spec_note', 'a', 'spec', ['w' => 12, 'rows' => 2]),
                    self::f('dept_id', 'p', 'ops', ['w' => 3]),
                    self::f('owner_id', 'u', 'ops', ['w' => 3]),
                    self::f('sub_owner_id', 'u', 'ops', ['w' => 3]),
                    self::f('introduced_on', 'dt', 'ops', ['w' => 3, 'show' => 'physical']),
                    self::f('vendor_nm', 's', 'ops', ['max' => 100, 'w' => 3, 'show' => 'physical']),
                    self::f('hw_eos_on', 'dt', 'eos', ['w' => 3, 'exp' => 'hw_eos', 'show' => 'physical']),
                    self::f('os_eos_on', 'dt', 'eos', ['w' => 3, 'exp' => 'os_eos']),
                    self::f('maint_vendor', 's', 'maint', ['max' => 100, 'w' => 3, 'show' => 'physical']),
                    self::f('maint_no', 's', 'maint', ['max' => 100, 'w' => 3, 'show' => 'physical']),
                    self::f('maint_from', 'dt', 'maint', ['w' => 2, 'show' => 'physical']),
                    self::f('maint_to', 'dt', 'maint', ['w' => 2, 'exp' => 'maint', 'show' => 'physical']),
                    self::f('maint_perpetual', 'b', 'maint', ['w' => 2, 'show' => 'physical']),
                    self::f('note', 'a', 'note', ['w' => 12, 'rows' => 3]),
                ],
            ],
            'software' => [
                'table' => 'asset_software', 'pk' => 'software_id', 'path' => 'software', 'owner' => 'SOFTWARE', 'name' => 'sw_nm',
                'sections' => ['basic', 'intro', 'ops', 'eos', 'maint', 'note'],
                'fields' => [
                    self::f('sw_nm', 's', 'basic', ['req' => 1, 'max' => 100, 'w' => 5]),
                    self::f('category_cd', 'c', 'basic', ['req' => 1, 'g' => 'ASSET_SW_CATEGORY', 'w' => 3]),
                    self::f('version', 's', 'basic', ['max' => 50, 'w' => 2]),
                    self::f('status_cd', 'c', 'basic', ['req' => 1, 'g' => 'ASSET_STATUS', 'w' => 2]),
                    self::f('vendor_nm', 's', 'basic', ['max' => 100, 'w' => 4]),
                    self::f('crit_cd', 'c', 'basic', ['g' => 'ASSET_CRIT', 'w' => 2]),
                    self::f('introduced_on', 'dt', 'intro', ['w' => 3]),
                    self::f('introduced_by', 'u', 'intro', ['w' => 3]),
                    self::f('intro_method_cd', 'c', 'intro', ['g' => 'ASSET_INTRO_METHOD', 'w' => 3]),
                    self::f('repo_url', 's', 'intro', ['max' => 300, 'w' => 3]),
                    self::f('intro_note', 'a', 'intro', ['w' => 12, 'rows' => 3]),
                    self::f('dept_id', 'p', 'ops', ['w' => 4]),
                    self::f('owner_id', 'u', 'ops', ['w' => 4]),
                    self::f('sub_owner_id', 'u', 'ops', ['w' => 4]),
                    self::f('eos_on', 'dt', 'eos', ['w' => 3, 'exp' => 'sw_eos']),
                    self::f('maint_vendor', 's', 'maint', ['max' => 100, 'w' => 3]),
                    self::f('maint_no', 's', 'maint', ['max' => 100, 'w' => 3]),
                    self::f('maint_from', 'dt', 'maint', ['w' => 2]),
                    self::f('maint_to', 'dt', 'maint', ['w' => 2, 'exp' => 'maint']),
                    self::f('maint_perpetual', 'b', 'maint', ['w' => 2]),
                    self::f('note', 'a', 'note', ['w' => 12, 'rows' => 3]),
                ],
            ],
            'license' => [
                'table' => 'asset_license', 'pk' => 'license_id', 'path' => 'licenses', 'owner' => 'LICENSE', 'name' => 'lic_nm',
                'sections' => ['basic', 'term', 'note'],
                'fields' => [
                    self::f('software_id', 'sw', 'basic', ['req' => 1, 'w' => 5]),
                    self::f('lic_nm', 's', 'basic', ['req' => 1, 'max' => 100, 'w' => 4]),
                    self::f('type_cd', 'c', 'basic', ['g' => 'ASSET_LIC_TYPE', 'w' => 3, 'l' => 'asset.f.lic_type']),
                    self::f('contract_no', 's', 'basic', ['max' => 100, 'w' => 4]),
                    self::f('license_key', 's', 'basic', ['max' => 1000, 'w' => 8]),
                    self::f('unit_cd', 'c', 'basic', ['g' => 'ASSET_LIC_UNIT', 'w' => 3]),
                    self::f('qty_total', 'i', 'basic', ['w' => 3]),
                    self::f('vendor_nm', 's', 'basic', ['max' => 100, 'w' => 3]),
                    self::f('valid_from', 'dt', 'term', ['w' => 3]),
                    self::f('valid_to', 'dt', 'term', ['w' => 3, 'exp' => 'license']),
                    self::f('perpetual', 'b', 'term', ['w' => 3]),
                    self::f('use_yn', 'b', 'term', ['w' => 3]),
                    self::f('note', 'a', 'note', ['w' => 12, 'rows' => 3]),
                ],
            ],
            'cert' => [
                'table' => 'asset_cert', 'pk' => 'cert_id', 'path' => 'certs', 'owner' => 'CERT', 'name' => 'cert_nm',
                'sections' => ['basic', 'ops', 'note'],
                'fields' => [
                    self::f('cert_nm', 's', 'basic', ['req' => 1, 'max' => 100, 'w' => 4]),
                    self::f('type_cd', 'c', 'basic', ['g' => 'ASSET_CERT_TYPE', 'w' => 2, 'l' => 'asset.f.cert_type']),
                    self::f('issuer', 's', 'basic', ['max' => 100, 'w' => 3]),
                    self::f('issued_on', 'dt', 'basic', ['w' => 3]),
                    self::f('expires_on', 'dt', 'basic', ['req' => 1, 'w' => 3, 'exp' => 'cert']),
                    self::f('auto_renew', 'b', 'basic', ['w' => 3]),
                    self::f('use_yn', 'b', 'basic', ['w' => 3]),
                    self::f('dept_id', 'p', 'ops', ['w' => 4]),
                    self::f('owner_id', 'u', 'ops', ['w' => 4]),
                    self::f('sub_owner_id', 'u', 'ops', ['w' => 4]),
                    self::f('note', 'a', 'note', ['w' => 12, 'rows' => 3]),
                ],
            ],
        ];
    }

    /** @return array<string,mixed> */
    public static function entity(string $name): array
    {
        return self::entities()[$name] ?? throw new \InvalidArgumentException('unknown asset entity: ' . $name);
    }

    public static function label(array $f): string
    {
        return t($f['l'] ?? 'asset.f.' . $f['k']);
    }

    /** 공통코드 그룹: 그룹 => [ko, ja, en, zh, [코드 => [ko, ja, en, zh]]] */
    public const CODES = [
        'ASSET_CATEGORY' => ['장비 분류', '機器分類', 'Equipment Category', '设备分类', [
            'SERVER' => ['서버', 'サーバー', 'Server', '服务器'],
            'NETWORK' => ['네트워크 장비', 'ネットワーク機器', 'Network Device', '网络设备'],
            'STORAGE' => ['스토리지', 'ストレージ', 'Storage', '存储'],
            'SECURITY' => ['보안 장비', 'セキュリティ機器', 'Security Device', '安全设备'],
            'OTHER' => ['기타', 'その他', 'Other', '其他'],
        ]],
        'ASSET_FORM' => ['형태', '形態', 'Form', '形态', [
            'PHYSICAL' => ['물리', '物理', 'Physical', '物理'],
            'VIRTUAL' => ['가상', '仮想', 'Virtual', '虚拟'],
        ]],
        'ASSET_LOCATION' => ['위치', '設置場所', 'Location', '位置', [
            'ONPREM' => ['온프레미스', 'オンプレミス', 'On-premises', '本地部署'],
            'CLOUD' => ['클라우드', 'クラウド', 'Cloud', '云'],
        ]],
        'ASSET_VIRT_PLATFORM' => ['가상화 플랫폼', '仮想化基盤', 'Virtualization Platform', '虚拟化平台', [
            'VMWARE' => ['VMware', 'VMware', 'VMware', 'VMware'],
            'HYPERV' => ['Hyper-V', 'Hyper-V', 'Hyper-V', 'Hyper-V'],
            'KVM' => ['KVM', 'KVM', 'KVM', 'KVM'],
            'PROXMOX' => ['Proxmox', 'Proxmox', 'Proxmox', 'Proxmox'],
            'NUTANIX' => ['Nutanix', 'Nutanix', 'Nutanix', 'Nutanix'],
            'OTHER' => ['기타', 'その他', 'Other', '其他'],
        ]],
        'ASSET_USAGE' => ['용도', '用途', 'Usage', '用途', [
            'PROD' => ['운영', '本番', 'Production', '生产'],
            'DEV' => ['개발', '開発', 'Development', '开发'],
            'TEST' => ['테스트', 'テスト', 'Test', '测试'],
            'DR' => ['재해복구', '災害復旧', 'Disaster Recovery', '灾备'],
            'ETC' => ['기타', 'その他', 'Other', '其他'],
        ]],
        'ASSET_STATUS' => ['자원 상태', '資産ステータス', 'Asset Status', '资产状态', [
            'PLANNED' => ['도입예정', '導入予定', 'Planned', '计划引入'],
            'ACTIVE' => ['운영', '運用中', 'In Operation', '运行中'],
            'IDLE' => ['유휴', '遊休', 'Idle', '闲置'],
            'RETIRING' => ['폐기예정', '廃棄予定', 'Retiring', '计划报废'],
            'RETIRED' => ['폐기', '廃棄', 'Retired', '已报废'],
        ]],
        'ASSET_CRIT' => ['중요도', '重要度', 'Criticality', '重要度', [
            'HIGH' => ['상', '高', 'High', '高'],
            'MID' => ['중', '中', 'Medium', '中'],
            'LOW' => ['하', '低', 'Low', '低'],
        ]],
        'ASSET_IP_USE' => ['IP 용도', 'IP用途', 'IP Usage', 'IP用途', [
            'MGMT' => ['관리', '管理', 'Management', '管理'],
            'SERVICE' => ['서비스', 'サービス', 'Service', '服务'],
            'ETC' => ['기타', 'その他', 'Other', '其他'],
        ]],
        'ASSET_SW_CATEGORY' => ['소프트웨어 분류', 'ソフトウェア分類', 'Software Category', '软件分类', [
            'SOLUTION' => ['솔루션', 'ソリューション', 'Solution', '解决方案'],
            'LICENSED' => ['상용 제품', '商用製品', 'Commercial Product', '商业产品'],
            'INHOUSE' => ['자체개발', '自社開発', 'In-house', '自主开发'],
            'OPENSOURCE' => ['오픈소스', 'オープンソース', 'Open Source', '开源'],
            'ETC' => ['기타', 'その他', 'Other', '其他'],
        ]],
        'ASSET_INTRO_METHOD' => ['도입 방식', '導入方式', 'Introduction Method', '引入方式', [
            'PURCHASE' => ['구매', '購入', 'Purchase', '采购'],
            'SUBSCRIPTION' => ['구독', 'サブスクリプション', 'Subscription', '订阅'],
            'INHOUSE' => ['자체개발', '自社開発', 'In-house', '自主开发'],
            'OPENSOURCE' => ['오픈소스', 'オープンソース', 'Open Source', '开源'],
            'ETC' => ['기타', 'その他', 'Other', '其他'],
        ]],
        'ASSET_LIC_TYPE' => ['라이선스 종류', 'ライセンス種別', 'License Type', '许可类型', [
            'PERPETUAL' => ['영구', '永久', 'Perpetual', '永久'],
            'SUBSCRIPTION' => ['구독', 'サブスクリプション', 'Subscription', '订阅'],
            'SITE' => ['사이트', 'サイト', 'Site', '站点'],
            'OPENSOURCE' => ['오픈소스', 'オープンソース', 'Open Source', '开源'],
            'ETC' => ['기타', 'その他', 'Other', '其他'],
        ]],
        'ASSET_LIC_UNIT' => ['라이선스 단위', 'ライセンス単位', 'License Unit', '许可单位', [
            'SERVER' => ['서버', 'サーバー', 'Server', '服务器'],
            'CORE' => ['코어', 'コア', 'Core', '核心'],
            'USER' => ['사용자', 'ユーザー', 'User', '用户'],
            'INSTANCE' => ['인스턴스', 'インスタンス', 'Instance', '实例'],
            'SITE' => ['사이트', 'サイト', 'Site', '站点'],
            'ETC' => ['기타', 'その他', 'Other', '其他'],
        ]],
        'ASSET_CERT_TYPE' => ['인증서 종류', '証明書種別', 'Certificate Type', '证书类型', [
            'SINGLE' => ['단일 도메인', '単一ドメイン', 'Single Domain', '单域名'],
            'WILDCARD' => ['와일드카드', 'ワイルドカード', 'Wildcard', '通配符'],
            'MULTI' => ['멀티 도메인', 'マルチドメイン', 'Multi Domain', '多域名'],
            'ETC' => ['기타', 'その他', 'Other', '其他'],
        ]],
    ];

    /** 현재 회사에 자원관리 공통코드를 채운다(이미 있는 그룹/코드/번역은 건드리지 않는다). */
    public static function seedCodes(): void
    {
        foreach (self::CODES as $group => [$ko, $ja, $en, $zh, $codes]) {
            if (Repo::find('code_group', ['group_cd' => $group]) === null) {
                Repo::insert('code_group', ['group_cd' => $group, 'group_nm' => $ko, 'use_yn' => 1]);
            }
            foreach (['ja' => $ja, 'en' => $en, 'zh' => $zh] as $l => $text) {
                Translations::addIfMissing('CODE_GROUP', $group, $l, $text);
            }
            $i = 0;
            foreach ($codes as $cd => [$cko, $cja, $cen, $czh]) {
                $i++;
                if (Repo::find('code', ['group_cd' => $group, 'code_cd' => $cd]) === null) {
                    Repo::insert('code', ['group_cd' => $group, 'code_cd' => $cd, 'code_nm' => $cko, 'sort_no' => $i, 'use_yn' => 1]);
                }
                foreach (['ja' => $cja, 'en' => $cen, 'zh' => $czh] as $l => $text) {
                    Translations::addIfMissing('CODE', $group . ':' . $cd, $l, $text);
                }
            }
        }
    }
}
