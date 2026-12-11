-- 자원관리: 서버/장비(물리·가상), 소프트웨어, 라이선스, SSL 인증서와 서로의 매핑.
-- 모든 일자는 'YYYY-MM-DD' 문자열, 만료 관련 컬럼은 같은 이름 규칙(…_to / …_on)을 따른다.

CREATE TABLE asset_server (
  company_cd       TEXT NOT NULL REFERENCES company(company_cd),
  server_id        INTEGER PRIMARY KEY,
  asset_no         TEXT NOT NULL,
  server_nm        TEXT NOT NULL,
  category_cd      TEXT NOT NULL DEFAULT 'SERVER',
  form_cd          TEXT NOT NULL DEFAULT 'PHYSICAL',
  location_cd      TEXT NOT NULL DEFAULT 'ONPREM',
  virt_host_yn     INTEGER NOT NULL DEFAULT 0,
  host_id          INTEGER,
  virt_platform_cd TEXT,
  vm_name          TEXT,
  vm_uid           TEXT,
  cluster_name     TEXT,
  site_nm          TEXT,
  rack_pos         TEXT,
  cloud_provider   TEXT,
  cloud_region     TEXT,
  instance_type    TEXT,
  maker            TEXT,
  model            TEXT,
  serial_no        TEXT,
  os_nm            TEXT,
  cpu_cores        INTEGER,
  mem_gb           REAL,
  disk_gb          REAL,
  spec_note        TEXT,
  usage_cd         TEXT,
  status_cd        TEXT NOT NULL DEFAULT 'ACTIVE',
  crit_cd          TEXT,
  dept_id          INTEGER,
  owner_id         INTEGER,
  sub_owner_id     INTEGER,
  introduced_on    TEXT,
  vendor_nm        TEXT,
  hw_eos_on        TEXT,
  os_eos_on        TEXT,
  maint_vendor     TEXT,
  maint_no         TEXT,
  maint_from       TEXT,
  maint_to         TEXT,
  maint_perpetual  INTEGER NOT NULL DEFAULT 0,
  note             TEXT,
  created_by       INTEGER,
  created_at       TEXT NOT NULL,
  updated_by       INTEGER,
  updated_at       TEXT,
  UNIQUE (company_cd, asset_no),
  UNIQUE (company_cd, server_id),
  FOREIGN KEY (company_cd, host_id) REFERENCES asset_server(company_cd, server_id),
  FOREIGN KEY (company_cd, dept_id) REFERENCES dept(company_cd, dept_id),
  FOREIGN KEY (company_cd, owner_id) REFERENCES user(company_cd, user_id),
  FOREIGN KEY (company_cd, sub_owner_id) REFERENCES user(company_cd, user_id)
);
CREATE INDEX ix_asset_server_host ON asset_server (company_cd, host_id);
CREATE INDEX ix_asset_server_status ON asset_server (company_cd, status_cd);

CREATE TABLE asset_server_attr (
  company_cd TEXT NOT NULL,
  attr_id    INTEGER PRIMARY KEY,
  server_id  INTEGER NOT NULL,
  attr_nm    TEXT NOT NULL,
  attr_val   TEXT,
  sort_no    INTEGER NOT NULL DEFAULT 0,
  FOREIGN KEY (company_cd, server_id) REFERENCES asset_server(company_cd, server_id)
);

CREATE TABLE asset_ip (
  company_cd TEXT NOT NULL,
  ip_id      INTEGER PRIMARY KEY,
  server_id  INTEGER NOT NULL,
  ip_addr    TEXT NOT NULL,
  use_cd     TEXT,
  note       TEXT,
  FOREIGN KEY (company_cd, server_id) REFERENCES asset_server(company_cd, server_id)
);
CREATE INDEX ix_asset_ip_addr ON asset_ip (company_cd, ip_addr);

CREATE TABLE asset_software (
  company_cd      TEXT NOT NULL REFERENCES company(company_cd),
  software_id     INTEGER PRIMARY KEY,
  sw_nm           TEXT NOT NULL,
  category_cd     TEXT NOT NULL DEFAULT 'SOLUTION',
  version         TEXT,
  vendor_nm       TEXT,
  introduced_on   TEXT,
  introduced_by   INTEGER,
  intro_method_cd TEXT,
  intro_note      TEXT,
  repo_url        TEXT,
  status_cd       TEXT NOT NULL DEFAULT 'ACTIVE',
  crit_cd         TEXT,
  dept_id         INTEGER,
  owner_id        INTEGER,
  sub_owner_id    INTEGER,
  eos_on          TEXT,
  maint_vendor    TEXT,
  maint_no        TEXT,
  maint_from      TEXT,
  maint_to        TEXT,
  maint_perpetual INTEGER NOT NULL DEFAULT 0,
  note            TEXT,
  created_by      INTEGER,
  created_at      TEXT NOT NULL,
  updated_by      INTEGER,
  updated_at      TEXT,
  UNIQUE (company_cd, software_id),
  FOREIGN KEY (company_cd, dept_id) REFERENCES dept(company_cd, dept_id),
  FOREIGN KEY (company_cd, introduced_by) REFERENCES user(company_cd, user_id),
  FOREIGN KEY (company_cd, owner_id) REFERENCES user(company_cd, user_id),
  FOREIGN KEY (company_cd, sub_owner_id) REFERENCES user(company_cd, user_id)
);

CREATE TABLE asset_software_server (
  company_cd      TEXT NOT NULL,
  software_id     INTEGER NOT NULL,
  server_id       INTEGER NOT NULL,
  install_path    TEXT,
  install_version TEXT,
  PRIMARY KEY (company_cd, software_id, server_id),
  FOREIGN KEY (company_cd, software_id) REFERENCES asset_software(company_cd, software_id),
  FOREIGN KEY (company_cd, server_id) REFERENCES asset_server(company_cd, server_id)
);

CREATE TABLE asset_account (
  company_cd  TEXT NOT NULL,
  account_id  INTEGER PRIMARY KEY,
  server_id   INTEGER,
  software_id INTEGER,
  login_id    TEXT NOT NULL,
  purpose     TEXT,
  access_note TEXT,
  secret_loc  TEXT,
  pw_changed_on TEXT,
  owner_id    INTEGER,
  note        TEXT,
  CHECK ((server_id IS NULL) <> (software_id IS NULL)),
  FOREIGN KEY (company_cd, server_id) REFERENCES asset_server(company_cd, server_id),
  FOREIGN KEY (company_cd, software_id) REFERENCES asset_software(company_cd, software_id),
  FOREIGN KEY (company_cd, owner_id) REFERENCES user(company_cd, user_id)
);

CREATE TABLE asset_license (
  company_cd  TEXT NOT NULL REFERENCES company(company_cd),
  license_id  INTEGER PRIMARY KEY,
  software_id INTEGER NOT NULL,
  lic_nm      TEXT NOT NULL,
  type_cd     TEXT,
  contract_no TEXT,
  license_key TEXT,
  unit_cd     TEXT,
  qty_total   INTEGER,
  valid_from  TEXT,
  valid_to    TEXT,
  perpetual   INTEGER NOT NULL DEFAULT 0,
  vendor_nm   TEXT,
  use_yn      INTEGER NOT NULL DEFAULT 1,
  note        TEXT,
  created_by  INTEGER,
  created_at  TEXT NOT NULL,
  updated_by  INTEGER,
  updated_at  TEXT,
  UNIQUE (company_cd, license_id),
  FOREIGN KEY (company_cd, software_id) REFERENCES asset_software(company_cd, software_id)
);
CREATE INDEX ix_asset_license_sw ON asset_license (company_cd, software_id);

CREATE TABLE asset_license_server (
  company_cd TEXT NOT NULL,
  license_id INTEGER NOT NULL,
  server_id  INTEGER NOT NULL,
  qty_used   INTEGER NOT NULL DEFAULT 1,
  PRIMARY KEY (company_cd, license_id, server_id),
  FOREIGN KEY (company_cd, license_id) REFERENCES asset_license(company_cd, license_id),
  FOREIGN KEY (company_cd, server_id) REFERENCES asset_server(company_cd, server_id)
);

CREATE TABLE asset_cert (
  company_cd   TEXT NOT NULL REFERENCES company(company_cd),
  cert_id      INTEGER PRIMARY KEY,
  cert_nm      TEXT NOT NULL,
  type_cd      TEXT,
  issuer       TEXT,
  issued_on    TEXT,
  expires_on   TEXT NOT NULL,
  auto_renew   INTEGER NOT NULL DEFAULT 0,
  dept_id      INTEGER,
  owner_id     INTEGER,
  sub_owner_id INTEGER,
  use_yn       INTEGER NOT NULL DEFAULT 1,
  note         TEXT,
  created_by   INTEGER,
  created_at   TEXT NOT NULL,
  updated_by   INTEGER,
  updated_at   TEXT,
  UNIQUE (company_cd, cert_id),
  FOREIGN KEY (company_cd, dept_id) REFERENCES dept(company_cd, dept_id),
  FOREIGN KEY (company_cd, owner_id) REFERENCES user(company_cd, user_id),
  FOREIGN KEY (company_cd, sub_owner_id) REFERENCES user(company_cd, user_id)
);

CREATE TABLE asset_cert_domain (
  company_cd TEXT NOT NULL,
  domain_id  INTEGER PRIMARY KEY,
  cert_id    INTEGER NOT NULL,
  domain_nm  TEXT NOT NULL,
  FOREIGN KEY (company_cd, cert_id) REFERENCES asset_cert(company_cd, cert_id)
);
CREATE INDEX ix_asset_cert_domain ON asset_cert_domain (company_cd, domain_nm);

CREATE TABLE asset_cert_software (
  company_cd  TEXT NOT NULL,
  cert_id     INTEGER NOT NULL,
  software_id INTEGER NOT NULL,
  PRIMARY KEY (company_cd, cert_id, software_id),
  FOREIGN KEY (company_cd, cert_id) REFERENCES asset_cert(company_cd, cert_id),
  FOREIGN KEY (company_cd, software_id) REFERENCES asset_software(company_cd, software_id)
);

CREATE TABLE asset_cert_server (
  company_cd TEXT NOT NULL,
  cert_id    INTEGER NOT NULL,
  server_id  INTEGER NOT NULL,
  PRIMARY KEY (company_cd, cert_id, server_id),
  FOREIGN KEY (company_cd, cert_id) REFERENCES asset_cert(company_cd, cert_id),
  FOREIGN KEY (company_cd, server_id) REFERENCES asset_server(company_cd, server_id)
);

CREATE TABLE asset_server_service (
  company_cd TEXT NOT NULL,
  server_id  INTEGER NOT NULL,
  service_id INTEGER NOT NULL,
  PRIMARY KEY (company_cd, server_id, service_id),
  FOREIGN KEY (company_cd, server_id) REFERENCES asset_server(company_cd, server_id),
  FOREIGN KEY (company_cd, service_id) REFERENCES service(company_cd, service_id)
);

CREATE TABLE asset_software_service (
  company_cd  TEXT NOT NULL,
  software_id INTEGER NOT NULL,
  service_id  INTEGER NOT NULL,
  PRIMARY KEY (company_cd, software_id, service_id),
  FOREIGN KEY (company_cd, software_id) REFERENCES asset_software(company_cd, software_id),
  FOREIGN KEY (company_cd, service_id) REFERENCES service(company_cd, service_id)
);

-- owner_type: SERVER / SOFTWARE / LICENSE / CERT (외래키 없음, 서비스 계층에서 소유 자원을 검증한다)
CREATE TABLE asset_attachment (
  company_cd  TEXT NOT NULL REFERENCES company(company_cd),
  attach_id   INTEGER PRIMARY KEY,
  owner_type  TEXT NOT NULL,
  owner_id    INTEGER NOT NULL,
  orig_name   TEXT NOT NULL,
  stored_name TEXT NOT NULL,
  mime_type   TEXT,
  size_byte   INTEGER,
  sha256      TEXT,
  uploaded_by INTEGER NOT NULL,
  uploaded_at TEXT NOT NULL,
  FOREIGN KEY (company_cd, uploaded_by) REFERENCES user(company_cd, user_id)
);
CREATE INDEX ix_asset_attach_owner ON asset_attachment (company_cd, owner_type, owner_id);
