-- 요청자의 제출 시점 부서(부서 ID). 최초 제출(작업일지는 등록) 때 한 번 기록하고 이후 바꾸지 않아, 사용자가 다른 부서로 이동해도 과거 요청은 당시 부서로 보인다.
-- 처리자·열람 범위 판정은 이 값을 쓰지 않고 사용자의 현재 부서를 쓴다. 임시저장(request_date 없음)은 비워 두었다가 제출할 때 채운다.
ALTER TABLE request ADD COLUMN requester_dept_id INTEGER;
UPDATE request
   SET requester_dept_id = (SELECT u.dept_id FROM user u WHERE u.company_cd = request.company_cd AND u.user_id = request.requester_id)
 WHERE request_date IS NOT NULL AND requester_dept_id IS NULL;
CREATE INDEX ix_request_dept ON request (company_cd, requester_dept_id);
