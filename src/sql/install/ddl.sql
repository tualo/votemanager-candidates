delimiter;

/*
 * Kandidaten-Profilplattform (votemanager-candidates).
 * Voraussetzung: Tabellen aus tualo/votemanager-application
 * (vm_application, vm_application_states, Auswahllisten) sind installiert.
 */


/* Profildaten (eigene Tabelle, Entscheidung siehe dev-docs) */
create table if not exists `vm_candidate_profile` (
    `email` varchar(255) not null,
    `unternehmenstaetigkeit` varchar(50) not null default '',
    `beschaeftigte` varchar(50) not null default '',
    `unterwahlgruppe` varchar(50) not null default '',
    `bezirk` varchar(50) not null default '',
    `website` varchar(255) not null default '',
    `linkedin` varchar(255) not null default '',
    `instagram` varchar(255) not null default '',
    `tiktok` varchar(255) not null default '',
    `facebook` varchar(255) not null default '',
    `wahlslogan` varchar(50) not null default '',
    
    `statement` text null,
    /* Bildausschnitt als Anteile (0..1) des Originalbilds + Seitenverhältnis des Originals */
    `foto_x` decimal(7,5) null,
    `foto_y` decimal(7,5) null,
    `foto_w` decimal(7,5) null,
    `foto_h` decimal(7,5) null,
    `foto_ratio` decimal(9,5) null,

    `created_at` timestamp null default current_timestamp(),
    `updated_at` timestamp null default current_timestamp() on update current_timestamp(),
    primary key (`email`),
    constraint `fk_vm_candidate_profile_application` foreign key (`email`)
        references `vm_application`(`email`)
        on update cascade on delete cascade
);

/* Kandidatenfoto: Datei-Inhalt liegt über den DSX-Dateimechanismus
   (__file_data beim Schreiben) in ds_files / ds_files_data; hier nur der Verweis. */
create table if not exists `vm_candidate_photos` (
    `email` varchar(255) not null,
    `file_id` varchar(36) null,
    `created_at` timestamp null default current_timestamp(),
    primary key (`email`),
    constraint `fk_vm_candidate_photos_application` foreign key (`email`)
        references `vm_application`(`email`)
        on update cascade on delete cascade
);

/* Lesesicht mit den __file_*-Spalten, damit dsfiles()/DSFiles::getBase64
   das Foto auflösen kann (Muster: view_readtable_kandidaten_bilder, Paket onlinevote) */
create or replace view `view_readtable_vm_candidate_photos` as
select
    `vm_candidate_photos`.`email` as `email`,
    `vm_candidate_photos`.`file_id`,
    `vm_candidate_photos`.`created_at` as `created_at`,
    `ds_files`.`name` as `__file_name`,
    `ds_files`.`path` as `path`,
    `ds_files`.`size` as `__file_size`,
    `ds_files`.`mtime` as `mtime`,
    `ds_files`.`ctime` as `ctime`,
    `ds_files`.`type` as `__file_type`,
    `ds_files`.`file_id` as `__file_id`,
    `ds_files`.`hash` as `hash`,
    '' as `__file_data`
from
    `vm_candidate_photos`
    left join `ds_files` on `vm_candidate_photos`.`file_id` = `ds_files`.`file_id`;

/* ds-Registrierung: ohne diese Metadaten laufen dstable()-Lese-/Schreibzugriffe
   aus den CMS-Templates ins Leere (entspricht dem Backoffice-"DDL-Refresh") */
call fill_ds('vm_candidate_profile');
call fill_ds_column('vm_candidate_profile');
call fill_ds_reference_table('vm_candidate_profile');
call fill_ds('vm_candidate_photos');
call fill_ds_column('vm_candidate_photos');
call fill_ds_reference_table('vm_candidate_photos');

update ds set read_table = 'view_readtable_vm_candidate_photos' where table_name = 'vm_candidate_photos';

/* Die __file_*-Spalten der Lesesicht in ds_column registrieren (fill_ds_column kennt
   nur die Basistabelle); ohne diese Einträge selektiert der DSX-Read sie nicht und
   dsfiles()/getBase64 kann das Foto nicht auflösen (Muster: tualocms_bilder.ds.sql). */
insert ignore into ds_column (`table_name`, `column_name`, `is_nullable`, `writeable`, `data_type`, `column_key`, `column_type`, `character_maximum_length`, `numeric_precision`, `numeric_scale`, `privileges`, `existsreal`) values
('vm_candidate_photos', '__file_data', 'NO',  0, 'char',     '', 'char(0)',      0,    null, null, 'select,insert,update,references', 1),
('vm_candidate_photos', '__file_id',   'YES', 0, 'varchar',  '', 'varchar(36)',  36,   null, null, 'select,insert,update,references', 1),
('vm_candidate_photos', '__file_name', 'YES', 0, 'varchar',  '', 'varchar(255)', 255,  null, null, 'select,insert,update,references', 1),
('vm_candidate_photos', '__file_size', 'YES', 0, 'int',      '', 'int(11)',      null, 10,   0,    'select,insert,update,references', 1),
('vm_candidate_photos', '__file_type', 'YES', 0, 'varchar',  '', 'varchar(255)', 255,  null, null, 'select,insert,update,references', 1),
('vm_candidate_photos', 'path',        'YES', 0, 'varchar',  '', 'varchar(255)', 255,  null, null, 'select,insert,update,references', 1),
('vm_candidate_photos', 'hash',        'YES', 0, 'varchar',  '', 'varchar(36)',  36,   null, null, 'select,insert,update,references', 1),
('vm_candidate_photos', 'mtime',       'YES', 0, 'datetime', '', 'datetime',     null, null, null, 'select,insert,update,references', 1),
('vm_candidate_photos', 'ctime',       'YES', 0, 'datetime', '', 'datetime',     null, null, null, 'select,insert,update,references', 1);

/* Zugriffsrechte für den CMS-Web-Benutzer (Rolle public-cms) und das Backoffice */
insert ignore into ds_access (`role`, `table_name`, `read`, `write`, `delete`, `append`, `existsreal`) values
('administration', 'vm_candidate_profile', 1, 1, 1, 1, 1),
('public-cms', 'vm_candidate_profile', 1, 1, 0, 1, 1),
('administration', 'vm_candidate_photos', 1, 1, 1, 1, 1),
('public-cms', 'vm_candidate_photos', 1, 1, 1, 1, 1);

/* Abschließender globaler Metadaten-Sync (entspricht dem Backoffice-"DDL-Refresh"):
   registriert insbesondere auch die Lesesicht view_readtable_vm_candidate_photos
   in ds/ds_column — ohne deren Spalten-Metadaten liefert der DSX-Read "_nofields_"
   und dsfiles()/getBase64 kann das Foto nicht auflösen. */
call fill_ds('');
call fill_ds_column('');
