delimiter ;

alter table vm_candidate_profile
    add column if not exists migrated_to_form boolean not null default 0,
    add column if not exists crop_migrated_to_form boolean not null default 0;

-- The legacy profile is authoritative for these keys only. Mark each row
-- in the same statement so reinstalling cannot restore stale profile values.
update vm_application a
join vm_candidate_profile p on p.email = a.email
set a.form = json_merge_patch(a.form, json_object(
        'unternehmenstaetigkeit', p.unternehmenstaetigkeit,
        'beschaeftigte', p.beschaeftigte,
        'unterwahlgruppe', p.unterwahlgruppe,
        'bezirk', p.bezirk,
        'website', p.website,
        'linkedin', p.linkedin,
        'instagram', p.instagram,
        'tiktok', p.tiktok,
        'facebook', p.facebook,
        'wahlslogan', p.wahlslogan,
        'statement', p.statement,
        'foto_x', p.foto_x,
        'foto_y', p.foto_y,
        'foto_w', p.foto_w,
        'foto_h', p.foto_h,
        'foto_ratio', p.foto_ratio
    )),
    a.updated_at = a.updated_at,
    p.updated_at = p.updated_at,
    p.migrated_to_form = 1,
    p.crop_migrated_to_form = 1
where p.migrated_to_form = 0 and json_type(a.form) = 'OBJECT';

-- Recover crops saved by older templates after the original migration.
update vm_application a
join vm_candidate_profile p on p.email = a.email
left join vm_candidate_photos photo on photo.email = a.email
set a.form = case
        when photo.file_id is not null and p.updated_at >= photo.created_at
            and p.foto_w > 0 and p.foto_h > 0
            and json_extract(a.form, '$.foto_w') is null and json_extract(a.form, '$.foto_h') is null
        then json_merge_patch(a.form, json_object(
            'foto_x', p.foto_x, 'foto_y', p.foto_y, 'foto_w', p.foto_w,
            'foto_h', p.foto_h, 'foto_ratio', p.foto_ratio
        ))
        else a.form
    end,
    a.updated_at = a.updated_at,
    p.updated_at = p.updated_at,
    p.crop_migrated_to_form = 1
where p.migrated_to_form = 1 and p.crop_migrated_to_form = 0 and json_type(a.form) = 'OBJECT';
