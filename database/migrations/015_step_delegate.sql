-- 처리자 대리 지정: 진행 중 요청의 현재 단계(회차)에 한해 지정된 사용자를 추가 처리자로 인정한다.
-- 단계가 넘어가거나 다시 활성화되면(회차 증가) 효력이 사라지고, 취소하면 revoked_at 이 채워진다. 이력은 남긴다.
CREATE TABLE step_delegate (
  company_cd  TEXT NOT NULL REFERENCES company(company_cd),
  delegate_id INTEGER PRIMARY KEY,
  request_id  INTEGER NOT NULL,
  rstep_id    INTEGER NOT NULL,
  round       INTEGER NOT NULL,
  user_id     INTEGER NOT NULL,
  assigned_by INTEGER NOT NULL,
  reason      TEXT NOT NULL,
  created_at  TEXT NOT NULL,
  revoked_at  TEXT,
  revoked_by  INTEGER,
  UNIQUE (company_cd, delegate_id),
  FOREIGN KEY (company_cd, request_id) REFERENCES request(company_cd, request_id),
  FOREIGN KEY (company_cd, rstep_id) REFERENCES request_step(company_cd, rstep_id),
  FOREIGN KEY (company_cd, user_id) REFERENCES user(company_cd, user_id),
  FOREIGN KEY (company_cd, assigned_by) REFERENCES user(company_cd, user_id)
);
CREATE INDEX ix_step_delegate_req  ON step_delegate (company_cd, request_id);
CREATE INDEX ix_step_delegate_user ON step_delegate (company_cd, user_id);
