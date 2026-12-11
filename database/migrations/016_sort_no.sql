-- 코드성 마스터(부서·서비스·롤·공통코드 그룹)의 표시 순서. 선택 목록과 관리 목록이 `sort_no, 이름(코드)` 순으로 정렬된다.
-- 기존 데이터는 지금 보이던 순서(부서명·서비스 코드·롤 코드·그룹 코드순)대로 1부터 채워 화면이 바뀌지 않게 한다. 새 항목은 화면에서 마지막 번호+1 이 기본값이다.
ALTER TABLE dept ADD COLUMN sort_no INTEGER NOT NULL DEFAULT 0;
ALTER TABLE service ADD COLUMN sort_no INTEGER NOT NULL DEFAULT 0;
ALTER TABLE role ADD COLUMN sort_no INTEGER NOT NULL DEFAULT 0;
ALTER TABLE code_group ADD COLUMN sort_no INTEGER NOT NULL DEFAULT 0;

UPDATE dept SET sort_no = (SELECT COUNT(*) + 1 FROM dept d2
  WHERE d2.company_cd = dept.company_cd AND (d2.dept_nm < dept.dept_nm OR (d2.dept_nm = dept.dept_nm AND d2.dept_id < dept.dept_id)));
UPDATE service SET sort_no = (SELECT COUNT(*) + 1 FROM service s2
  WHERE s2.company_cd = service.company_cd AND s2.service_cd < service.service_cd);
UPDATE role SET sort_no = (SELECT COUNT(*) + 1 FROM role r2
  WHERE r2.company_cd = role.company_cd AND r2.role_cd < role.role_cd);
UPDATE code_group SET sort_no = (SELECT COUNT(*) + 1 FROM code_group g2
  WHERE g2.company_cd = code_group.company_cd AND g2.group_cd < code_group.group_cd);
