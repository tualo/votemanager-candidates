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
