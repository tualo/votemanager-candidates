delimiter ;

insert ignore into tualocms_page (tualocms_page, path, pug_file, title)
values ('profil', '/profil', 'vm-candidates', 'Kandidatenprofil');

insert ignore into tualocms_page_middleware (tualocms_page, tualocms_middleware, position)
values
-- ('profil', '\\Tualo\\Office\\CMS\\CMSMiddleware\\Session', 1),
('profil', '\\Tualo\\Office\\CMS\\CMSMiddleware\\Request', 2),
('profil', '\\Tualo\\Office\\Mail\\CMSMiddleware\\Mail', 3),
('profil', '\\Tualo\\Office\\PUG\\CMSMiddleware\\PUG', 4),
('kandidaten', '\\Tualo\\Office\\CMS\\CMSMiddleware\\UserData', 5);
