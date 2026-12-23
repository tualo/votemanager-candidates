delimiter ;

create table if not exists  vm_candidates_fields (
    field_name varchar(255) primary key not null,
    field_label varchar(255) not null,
    field_type varchar(255) not null,
    field_required boolean not null default 0,
    
    field_backend_visible boolean not null default 1,
    field_backend_editable boolean not null default 1,
    
    field_section varchar(255),
    sort_order int not null default 0,
    foreign key (field_type) references vm_application_fields_types(field_type)
);

alter table vm_candidates_fields
    add column if not exists field_list_visible boolean not null default 0,
    add column if not exists field_list_filter boolean not null default 0;