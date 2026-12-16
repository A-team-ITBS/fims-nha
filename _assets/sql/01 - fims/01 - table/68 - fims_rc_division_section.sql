-- ============================================================================
-- Responsibility Center — DIVISIONS and SECTIONS, in ONE table (not rows of fims.responsibility_code). unit_type says which one a row is:
--
--   Division  belongs to a responsibility center        -> rc_id = fims.responsibility_code.rc_id (the Department / Regional Office / ... it sits under,
--                                                          e.g. 013 Financial Management Department (FMD)); parent_unit_id is NULL
--   Section   belongs to a Division (a row of this table) -> parent_unit_id = that Division's unit_id; rc_id is NULL (the department is the division's)
--
--   unit_id         key. The seed (51 - rc_division_section.sql) uses the old department_id (110 Division, 111 its Section ...); new ones made on the
--                   Department Management page are DIV-001, DIV-002 ... and SEC-001, SEC-002 ... (DepartmentManagementService)
--   unit_code       FOLLOWS THE PARENT'S CODE: a Division <parent rc_code>-NN (35-074-0000000-031 -> 35-074-0000000-031-01), a Section <division code>-NN
--                   (35-074-0000000-031-01-01); made when left blank, may be typed; unique across the table
--   status          Active / Inactive (an Inactive one is not offered on the User Access form)
--   source_document where the row comes from
--
-- The CHECK keeps each type to its own parent column. That a Section's parent is a DIVISION (not another Section) is checked by DepartmentManagementService.
-- uac.users.sub_department keeps the unit_id of the user's Division and uac.users.sub_group the unit_id of the user's Section (UserAccessService checks them).
-- ============================================================================
CREATE TABLE IF NOT EXISTS fims.rc_division_section (
    unit_id         VARCHAR(10)  PRIMARY KEY,
    unit_type       VARCHAR(10)  NOT NULL CHECK (unit_type IN ('Division', 'Section')),
    rc_id           VARCHAR(10)  REFERENCES fims.responsibility_code(rc_id),
    parent_unit_id  VARCHAR(10)  REFERENCES fims.rc_division_section(unit_id),
    unit_code       VARCHAR(60)  NOT NULL UNIQUE,
    unit_name       VARCHAR(255) NOT NULL,
    status          VARCHAR(20)  NOT NULL DEFAULT 'Active',
    source_document VARCHAR(255),
    CONSTRAINT chk_rc_division_section_parent CHECK (
        (unit_type = 'Division' AND rc_id IS NOT NULL AND parent_unit_id IS NULL)
        OR (unit_type = 'Section' AND rc_id IS NULL AND parent_unit_id IS NOT NULL)
    )
);

CREATE INDEX IF NOT EXISTS idx_rc_division_section_rc_id ON fims.rc_division_section (rc_id);
CREATE INDEX IF NOT EXISTS idx_rc_division_section_parent ON fims.rc_division_section (parent_unit_id);
