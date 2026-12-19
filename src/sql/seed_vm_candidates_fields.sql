START TRANSACTION;

INSERT INTO vm_application_fields_types (field_type, field_label) VALUES
    ('combobox_vm_application_beschaeftigte_id', 'Beschäftigte am Standort Berlin'),
    ('combobox_vm_application_unterwahlgruppen_id', 'Unterwahlgruppe'),
    ('combobox_vm_application_bezirke_id', 'Bezirk')
ON DUPLICATE KEY UPDATE field_type = VALUES(field_type);

INSERT INTO vm_candidates_fields (
    field_name, field_label, field_type, field_required,
    field_backend_visible, field_backend_editable, field_section, sort_order
) VALUES
    ('unternehmenstaetigkeit', 'Unternehmenstätigkeit', 'text', 0, 1, 1, 'Profil', 10),
    ('beschaeftigte', 'Beschäftigte am Standort Berlin', 'combobox_vm_application_beschaeftigte_id', 0, 1, 1, 'Profil', 20),
    ('unterwahlgruppe', 'Unterwahlgruppe', 'combobox_vm_application_unterwahlgruppen_id', 0, 1, 1, 'Profil', 30),
    ('bezirk', 'Bezirk', 'combobox_vm_application_bezirke_id', 0, 1, 1, 'Profil', 40),
    ('website', 'Website des Unternehmens', 'url', 0, 1, 1, 'Profil', 50),
    ('linkedin', 'LinkedIn', 'url', 0, 1, 1, 'Profil', 60),
    ('instagram', 'Instagram', 'url', 0, 1, 1, 'Profil', 70),
    ('tiktok', 'TikTok', 'url', 0, 1, 1, 'Profil', 80),
    ('facebook', 'Facebook', 'url', 0, 1, 1, 'Profil', 90),
    ('wahlslogan', 'Mein Wahlslogan', 'text', 0, 1, 1, 'Profil', 100),
    ('statement', 'Das will ich für die Berliner Wirtschaft erreichen', 'langtext', 0, 1, 1, 'Profil', 110)
ON DUPLICATE KEY UPDATE field_name = VALUES(field_name);

COMMIT;
