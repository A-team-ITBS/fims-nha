-- ============================================================================
-- Divisions and Sections now share ONE table, fims.rc_division_section ("68 - fims_rc_division_section.sql"). An earlier version of this work kept them in
-- two — fims.rc_division and fims.rc_section ("66 - fims_rc_divisions.sql", "67 - fims_rc_sections.sql", since removed). A database that already has those two
-- gets their rows copied here (same ids, so uac.users.sub_department / sub_group stay valid) and the two tables dropped. All in one block: if the copy fails
-- nothing is dropped. A database that never had them does nothing here. Safe to run any number of times.
-- ============================================================================
DO $$
BEGIN
    IF to_regclass('fims.rc_division') IS NOT NULL THEN
        INSERT INTO fims.rc_division_section (unit_id, unit_type, rc_id, parent_unit_id, unit_code, unit_name, status, source_document)
        SELECT division_id, 'Division', rc_id, NULL, division_code, division_name, status, source_document
          FROM fims.rc_division
        ON CONFLICT (unit_id) DO NOTHING;
    END IF;

    IF to_regclass('fims.rc_section') IS NOT NULL THEN
        INSERT INTO fims.rc_division_section (unit_id, unit_type, rc_id, parent_unit_id, unit_code, unit_name, status, source_document)
        SELECT section_id, 'Section', NULL, division_id, section_code, section_name, status, source_document
          FROM fims.rc_section
        ON CONFLICT (unit_id) DO NOTHING;
        DROP TABLE fims.rc_section;
    END IF;

    IF to_regclass('fims.rc_division') IS NOT NULL THEN
        DROP TABLE fims.rc_division;
    END IF;
END $$;
