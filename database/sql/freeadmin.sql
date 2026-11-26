-- =======================================================================
-- FreeAdmin 数据库脚本（自动生成，来源：官方迁移 + 初始化数据的实际结果）
-- 默认表前缀：fa_    字符集：utf8mb4
--
-- 用途：不想跑 PHP 迁移时，直接把本文件导入 MySQL 即可得到完整表结构与初始数据。
--   mysql -u root -p 你的库名 < freeadmin.sql
--   或在 phpMyAdmin / Navicat 中选择 utf8mb4 库后“导入”本文件。
--
-- 说明：
--   1) 全部语句幂等：CREATE TABLE IF NOT EXISTS + INSERT IGNORE，重复导入不会破坏已有数据；
--   2) 不含管理员账号数据：超级管理员由安装向导 / php think freeadmin:install 按你填写的密码创建；
--   3) 不含权限节点数据：fa_auth_node 由安装流程扫描控制器注解后写入；
--   4) 若要换用其他表前缀，全局替换表名中的 `fa_` 即可（安装向导的 SQL 模式会自动替换）。
-- =======================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- -------------------------------------------------- fa_migrations
CREATE TABLE IF NOT EXISTS `fa_migrations` (
  `version` bigint(20) NOT NULL,
  `migration_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `start_time` timestamp NULL DEFAULT NULL,
  `end_time` timestamp NULL DEFAULT NULL,
  `breakpoint` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000001, 'CreateAdminTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000002, 'CreateRoleTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000003, 'CreateAdminRoleTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000004, 'CreateAuthNodeTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000005, 'CreateRoleNodeTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000006, 'CreateMenuTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000007, 'CreateAdminPrefTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000008, 'CreateConfigGroupTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000009, 'CreateConfigTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000010, 'CreateDictTypeTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000011, 'CreateDictItemTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000012, 'CreateLogTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000013, 'CreateLoginLogTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000014, 'CreateTrashTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000015, 'CreateUploadTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000016, 'CreateApiTokenTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000017, 'CreateApiLogTable', '2026-11-25 22:00:23', '2026-11-25 22:00:23', 0);

-- -------------------------------------------------- fa_admin
CREATE TABLE IF NOT EXISTS `fa_admin` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(50) DEFAULT NULL COMMENT '登录账号',
  `nickname` varchar(50) DEFAULT NULL COMMENT '昵称',
  `avatar` varchar(255) DEFAULT '' COMMENT '头像',
  `password` varchar(255) DEFAULT NULL COMMENT '密码哈希（bcrypt）',
  `salt` varchar(32) DEFAULT '' COMMENT '密码盐（兼容保留）',
  `mobile` varchar(20) DEFAULT '' COMMENT '手机号',
  `email` varchar(100) DEFAULT '' COMMENT '邮箱',
  `is_super` tinyint(1) unsigned DEFAULT '0' COMMENT '1=超级管理员',
  `status` tinyint(1) unsigned DEFAULT '1' COMMENT '1=启用 0=禁用',
  `last_login_time` int(11) unsigned DEFAULT '0' COMMENT '最后登录时间',
  `last_login_ip` varchar(64) DEFAULT '' COMMENT '最后登录IP',
  `login_fail` smallint(6) unsigned DEFAULT '0' COMMENT '连续登录失败次数',
  `lock_until` int(11) unsigned DEFAULT '0' COMMENT '锁定截止时间',
  `ip_whitelist` varchar(500) DEFAULT '' COMMENT '登录IP白名单，逗号分隔',
  `remark` varchar(255) DEFAULT '' COMMENT '备注',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  `delete_time` int(11) unsigned DEFAULT NULL COMMENT '软删除时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_admin_username` (`username`),
  KEY `idx_admin_delete_time` (`delete_time`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COMMENT='管理员表';

-- -------------------------------------------------- fa_role
CREATE TABLE IF NOT EXISTS `fa_role` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `pid` int(11) unsigned DEFAULT '0' COMMENT '上级角色（支持角色分组层级）',
  `name` varchar(50) DEFAULT NULL COMMENT '角色名称',
  `remark` varchar(255) DEFAULT '' COMMENT '备注',
  `sort` int(11) unsigned DEFAULT '0' COMMENT '排序',
  `status` tinyint(1) unsigned DEFAULT '1' COMMENT '1=启用 0=禁用',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  `delete_time` int(11) unsigned DEFAULT NULL COMMENT '软删除时间',
  PRIMARY KEY (`id`),
  KEY `idx_role_pid` (`pid`),
  KEY `idx_role_delete_time` (`delete_time`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COMMENT='角色表';
INSERT IGNORE INTO `fa_role` (`id`, `pid`, `name`, `remark`, `sort`, `status`, `create_time`, `update_time`, `delete_time`) VALUES (1, 0, '系统运维', '负责管理员、角色、菜单、节点等系统模块维护', 10, 1, 1795615223, 1795615223, NULL);
INSERT IGNORE INTO `fa_role` (`id`, `pid`, `name`, `remark`, `sort`, `status`, `create_time`, `update_time`, `delete_time`) VALUES (2, 0, '内容编辑', '仅可维护业务内容数据', 20, 1, 1795615223, 1795615223, NULL);
INSERT IGNORE INTO `fa_role` (`id`, `pid`, `name`, `remark`, `sort`, `status`, `create_time`, `update_time`, `delete_time`) VALUES (3, 0, '只读审计', '仅可查看操作日志与接口日志', 30, 1, 1795615223, 1795615223, NULL);

-- -------------------------------------------------- fa_admin_role
CREATE TABLE IF NOT EXISTS `fa_admin_role` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `admin_id` int(11) unsigned DEFAULT '0' COMMENT '管理员ID',
  `role_id` int(11) unsigned DEFAULT '0' COMMENT '角色ID',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_admin_role` (`admin_id`,`role_id`),
  KEY `idx_admin_role_role_id` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='管理员-角色关联表';

-- -------------------------------------------------- fa_auth_node
CREATE TABLE IF NOT EXISTS `fa_auth_node` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `app` varchar(50) DEFAULT 'admin' COMMENT '应用名',
  `controller` varchar(80) DEFAULT '' COMMENT '控制器（小写下划线，多级用/分隔）',
  `action` varchar(80) DEFAULT '' COMMENT '方法（小写下划线）',
  `sign` varchar(160) DEFAULT '' COMMENT '唯一标识 app/controller/action',
  `title` varchar(100) DEFAULT '' COMMENT '节点名称',
  `module` varchar(50) DEFAULT '' COMMENT '模块分组',
  `is_menu` tinyint(1) unsigned DEFAULT '0' COMMENT '是否绑定菜单',
  `status` tinyint(1) unsigned DEFAULT '1' COMMENT '1=启用 0=已失效',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_auth_node_sign` (`sign`),
  KEY `idx_auth_node_app_controller` (`app`,`controller`)
) ENGINE=InnoDB AUTO_INCREMENT=92 DEFAULT CHARSET=utf8mb4 COMMENT='权限节点表';

-- -------------------------------------------------- fa_role_node
CREATE TABLE IF NOT EXISTS `fa_role_node` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `role_id` int(11) unsigned DEFAULT '0' COMMENT '角色ID',
  `node_id` int(11) unsigned DEFAULT '0' COMMENT '节点ID',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_role_node` (`role_id`,`node_id`),
  KEY `idx_role_node_node_id` (`node_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='角色-权限节点关联表';


-- -------------------------------------------------- fa_menu
CREATE TABLE IF NOT EXISTS `fa_menu` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `pid` int(11) unsigned DEFAULT '0' COMMENT '上级菜单ID',
  `app` varchar(50) DEFAULT 'admin' COMMENT '所属应用',
  `type` tinyint(1) unsigned DEFAULT '1' COMMENT '0=目录 1=页面菜单 2=按钮',
  `title` varchar(50) DEFAULT '' COMMENT '菜单标题',
  `icon` varchar(50) DEFAULT '' COMMENT 'Layui 图标类名',
  `url` varchar(255) DEFAULT '' COMMENT '地址，如 admin/index/index',
  `node_sign` varchar(160) DEFAULT '' COMMENT '绑定的权限节点标识',
  `sort` int(11) unsigned DEFAULT '0' COMMENT '排序',
  `status` tinyint(1) unsigned DEFAULT '1' COMMENT '1=显示 0=隐藏',
  `target` tinyint(1) unsigned DEFAULT '0' COMMENT '0=当前窗口 1=新窗口',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_menu_pid` (`pid`),
  KEY `idx_menu_node_sign` (`node_sign`)
) ENGINE=InnoDB AUTO_INCREMENT=61 DEFAULT CHARSET=utf8mb4 COMMENT='菜单表';
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (1, 0, 'admin', 1, '控制台', 'layui-icon-console', 'admin/index/console', 'admin/index/console', 10, 1, 0, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (2, 0, 'admin', 0, '权限管理', 'layui-icon-user', '', '', 20, 1, 0, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (3, 2, 'admin', 1, '管理员管理', 'layui-icon-username', 'admin/admin/index', 'admin/admin/index', 10, 1, 0, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (4, 3, 'admin', 2, '新增管理员', '', '', 'admin/admin/add', 11, 1, 0, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (5, 3, 'admin', 2, '编辑管理员', '', '', 'admin/admin/edit', 12, 1, 0, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (6, 3, 'admin', 2, '删除管理员', '', '', 'admin/admin/delete', 13, 1, 0, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (7, 3, 'admin', 2, '修改状态', '', '', 'admin/admin/status', 14, 1, 0, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (8, 3, 'admin', 2, '重置密码', '', '', 'admin/admin/reset_pwd', 15, 1, 0, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (9, 3, 'admin', 2, '登录日志', '', '', 'admin/admin/log', 16, 1, 0, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (10, 2, 'admin', 1, '角色管理', 'layui-icon-group', 'admin/role/index', 'admin/role/index', 20, 1, 0, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (11, 10, 'admin', 2, '新增角色', '', '', 'admin/role/add', 21, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (12, 10, 'admin', 2, '编辑角色', '', '', 'admin/role/edit', 22, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (13, 10, 'admin', 2, '删除角色', '', '', 'admin/role/delete', 23, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (14, 10, 'admin', 2, '修改状态', '', '', 'admin/role/status', 24, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (15, 10, 'admin', 2, '权限分配', '', '', 'admin/role/auth', 25, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (16, 2, 'admin', 1, '菜单管理', 'layui-icon-read', 'admin/menu/index', 'admin/menu/index', 30, 1, 0, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (17, 16, 'admin', 2, '新增菜单', '', '', 'admin/menu/add', 31, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (18, 16, 'admin', 2, '编辑菜单', '', '', 'admin/menu/edit', 32, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (19, 16, 'admin', 2, '删除菜单', '', '', 'admin/menu/delete', 33, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (20, 16, 'admin', 2, '排序保存', '', '', 'admin/menu/sort', 34, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (21, 2, 'admin', 1, '权限节点', 'layui-icon-auz', 'admin/node/index', 'admin/node/index', 40, 1, 0, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (22, 21, 'admin', 2, '扫描节点', '', '', 'admin/node/scan', 41, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (23, 21, 'admin', 2, '编辑节点', '', '', 'admin/node/edit', 42, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (24, 21, 'admin', 2, '删除节点', '', '', 'admin/node/delete', 43, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (25, 21, 'admin', 2, '修改状态', '', '', 'admin/node/status', 44, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (26, 0, 'admin', 0, '系统管理', 'layui-icon-set', '', '', 30, 1, 0, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (27, 26, 'admin', 1, '系统配置', 'layui-icon-slider', 'admin/config/index', 'admin/config/index', 10, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (28, 27, 'admin', 2, '保存配置', '', '', 'admin/config/save', 11, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (29, 27, 'admin', 2, '分组管理', '', '', 'admin/config/group', 12, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (30, 27, 'admin', 2, '新增配置', '', '', 'admin/config/add', 13, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (31, 27, 'admin', 2, '编辑配置', '', '', 'admin/config/edit', 14, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (32, 27, 'admin', 2, '删除配置', '', '', 'admin/config/delete', 15, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (33, 26, 'admin', 1, '数据字典', 'layui-icon-note', 'admin/dict/index', 'admin/dict/index', 20, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (34, 33, 'admin', 2, '字典项管理', '', '', 'admin/dict/item', 21, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (35, 33, 'admin', 2, '新增类型', '', '', 'admin/dict/type_add', 22, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (36, 33, 'admin', 2, '编辑类型', '', '', 'admin/dict/type_edit', 23, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (37, 33, 'admin', 2, '删除类型', '', '', 'admin/dict/type_delete', 24, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (38, 33, 'admin', 2, '新增字典项', '', '', 'admin/dict/item_add', 25, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (39, 33, 'admin', 2, '编辑字典项', '', '', 'admin/dict/item_edit', 26, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (40, 33, 'admin', 2, '删除字典项', '', '', 'admin/dict/item_delete', 27, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (41, 26, 'admin', 1, '文件上传', 'layui-icon-upload-drag', 'admin/upload/index', 'admin/upload/index', 30, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (42, 41, 'admin', 2, '删除文件', '', '', 'admin/upload/remove', 31, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (43, 26, 'admin', 1, '回收站', 'layui-icon-delete', 'admin/trash/index', 'admin/trash/index', 40, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (44, 43, 'admin', 2, '还原数据', '', '', 'admin/trash/restore', 41, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (45, 43, 'admin', 2, '彻底删除', '', '', 'admin/trash/delete', 42, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (46, 43, 'admin', 2, '清空数据表', '', '', 'admin/trash/clear', 43, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (47, 26, 'admin', 1, '操作日志', 'layui-icon-log', 'admin/log/index', 'admin/log/index', 50, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (48, 47, 'admin', 2, '日志详情', '', '', 'admin/log/detail', 51, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (49, 47, 'admin', 2, '导出日志', '', '', 'admin/log/export', 52, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (50, 47, 'admin', 2, '清理日志', '', '', 'admin/log/clear', 53, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (51, 26, 'admin', 1, '接口日志', 'layui-icon-console', 'admin/log/api', 'admin/log/api', 60, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (52, 0, 'admin', 0, '接口服务', 'layui-icon-transfer', '', '', 40, 1, 0, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (53, 52, 'api', 1, '接口文档', 'layui-icon-template-1', 'api/doc/index', 'api/doc/index', 10, 1, 1, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (54, 0, 'admin', 0, '个人中心', 'layui-icon-my', '', '', 90, 1, 0, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (55, 54, 'admin', 1, '基本资料', 'layui-icon-username', 'admin/profile/index', 'admin/profile/index', 10, 1, 0, 1795615224, 1795615224);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (56, 54, 'admin', 1, '布局设置', 'layui-icon-screen-full', 'admin/layout/index', 'admin/layout/index', 20, 1, 0, 1795615224, 1795615224);

-- -------------------------------------------------- fa_admin_pref
CREATE TABLE IF NOT EXISTS `fa_admin_pref` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `admin_id` int(11) unsigned DEFAULT '0' COMMENT '管理员ID',
  `layout` varchar(20) DEFAULT 'side' COMMENT '布局：side/side_top/top/mixed',
  `theme` varchar(20) DEFAULT 'default' COMMENT '整体主题',
  `sidebar_theme` varchar(20) DEFAULT 'dark' COMMENT '侧边栏主题',
  `menu_collapse` tinyint(1) unsigned DEFAULT '0' COMMENT '侧边栏是否默认折叠',
  `tab_mode` tinyint(1) unsigned DEFAULT '1' COMMENT '多标签页开关',
  `extra` json DEFAULT NULL COMMENT '额外偏好（JSON）',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_admin_pref_admin_id` (`admin_id`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COMMENT='管理员个性化配置表（布局偏好按管理员独立保存）';

-- -------------------------------------------------- fa_config_group
CREATE TABLE IF NOT EXISTS `fa_config_group` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) DEFAULT '' COMMENT '分组名称',
  `code` varchar(50) DEFAULT '' COMMENT '分组标识',
  `icon` varchar(50) DEFAULT '' COMMENT 'Layui 图标类名',
  `sort` int(11) unsigned DEFAULT '0' COMMENT '排序',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_config_group_code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COMMENT='系统配置分组表';
INSERT IGNORE INTO `fa_config_group` (`id`, `name`, `code`, `icon`, `sort`, `create_time`, `update_time`) VALUES (1, '站点设置', 'site', 'layui-icon-home', 10, 1795615223, NULL);
INSERT IGNORE INTO `fa_config_group` (`id`, `name`, `code`, `icon`, `sort`, `create_time`, `update_time`) VALUES (2, '系统参数', 'system', 'layui-icon-set', 20, 1795615223, NULL);
INSERT IGNORE INTO `fa_config_group` (`id`, `name`, `code`, `icon`, `sort`, `create_time`, `update_time`) VALUES (3, '上传设置', 'upload', 'layui-icon-upload-drag', 30, 1795615223, NULL);
INSERT IGNORE INTO `fa_config_group` (`id`, `name`, `code`, `icon`, `sort`, `create_time`, `update_time`) VALUES (4, '接口设置', 'api', 'layui-icon-transfer', 40, 1795615223, NULL);
INSERT IGNORE INTO `fa_config_group` (`id`, `name`, `code`, `icon`, `sort`, `create_time`, `update_time`) VALUES (5, '安全设置', 'safe', 'layui-icon-vercode', 50, 1795615223, NULL);

-- -------------------------------------------------- fa_config
CREATE TABLE IF NOT EXISTS `fa_config` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `group_id` int(11) unsigned DEFAULT '0' COMMENT '分组ID',
  `code` varchar(80) DEFAULT '' COMMENT '配置标识',
  `title` varchar(80) DEFAULT '' COMMENT '配置名称',
  `type` varchar(20) DEFAULT 'text' COMMENT 'text/textarea/number/switch/select/image/file',
  `value` text COMMENT '配置值',
  `options` text COMMENT '选项JSON，select 类型使用',
  `tip` varchar(255) DEFAULT '' COMMENT '填写提示',
  `sort` int(11) unsigned DEFAULT '0' COMMENT '排序',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_config_code` (`code`),
  KEY `idx_config_group_id` (`group_id`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COMMENT='系统配置项表';
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (1, 1, 'site_name', '站点名称', 'text', 'FreeAdmin', '', '显示在登录页与后台顶部', 10, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (2, 1, 'site_logo', '站点 Logo', 'image', '', '', '建议尺寸 120x32，留空显示文字', 20, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (3, 1, 'site_copyright', '版权信息', 'text', 'Copyright © FreeAdmin', '', '后台底部展示', 30, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (4, 2, 'page_size', '列表默认每页条数', 'number', 20, '', '表格接口未传 limit 时使用', 10, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (5, 2, 'login_captcha', '登录验证码', 'switch', 0, '', '1=开启图形验证码', 20, 1795615223, 1795662390);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (6, 2, 'demo_switch', '演示开关', 'switch', 0, '', '配置项类型示例，可自行删除', 90, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (7, 2, 'demo_select', '演示下拉', 'select', 'layui', '[\"layui\",\"bootstrap\",\"element\"]', '配置项类型示例，可自行删除', 100, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (8, 3, 'upload_max_size', '单文件大小上限(KB)', 'number', 10240, '', '0 表示使用 config/freeadmin.php 中的默认值', 10, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (9, 3, 'upload_allow_ext', '允许上传后缀', 'textarea', 'jpg,jpeg,png,gif,webp,bmp,ico,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,zip,rar,7z,mp3,mp4', '', '英文逗号分隔，可执行后缀永久禁止', 20, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (10, 4, 'api.aes_key', 'AES-256 密钥', 'text', '', '', '必须 32 字节；留空则读取 .env 的 SECURITY.AES_KEY，后台保存将加密入库', 10, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (11, 4, 'api.sign_secret', '签名密钥', 'text', '', '', 'HMAC-SHA256 密钥；留空则读取 .env 的 SECURITY.SIGN_SECRET', 20, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (12, 4, 'api_clients', 'API 客户端', 'textarea', '[{\"client_id\":\"freeadmin_client\",\"client_secret\":\"freeadmin_secret_123456\",\"remark\":\"默认联调客户端\"}]', '', 'JSON 数组，与 config/freeadmin.php 的 api.clients 合并生效', 30, 1795615223, 1795615223);

-- -------------------------------------------------- fa_dict_type
CREATE TABLE IF NOT EXISTS `fa_dict_type` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) DEFAULT '' COMMENT '字典名称',
  `code` varchar(50) DEFAULT '' COMMENT '字典标识',
  `remark` varchar(255) DEFAULT '' COMMENT '备注',
  `status` tinyint(1) unsigned DEFAULT '1' COMMENT '1=启用 0=禁用',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_dict_type_code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COMMENT='字典类型表';
INSERT IGNORE INTO `fa_dict_type` (`id`, `name`, `code`, `remark`, `status`, `create_time`, `update_time`) VALUES (1, '通用状态', 'status', '框架内置：列表开关、标签渲染通用字典', 1, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_dict_type` (`id`, `name`, `code`, `remark`, `status`, `create_time`, `update_time`) VALUES (2, '是/否', 'yesno', '布尔型展示字典', 1, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_dict_type` (`id`, `name`, `code`, `remark`, `status`, `create_time`, `update_time`) VALUES (3, '菜单类型', 'menu_type', '菜单管理页类型列标签', 1, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_dict_type` (`id`, `name`, `code`, `remark`, `status`, `create_time`, `update_time`) VALUES (4, '接口加密方式', 'api_encrypt', '接口日志页展示是否加密', 1, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_dict_type` (`id`, `name`, `code`, `remark`, `status`, `create_time`, `update_time`) VALUES (5, '演示字典', 'demo_flag', 'CRUD 生成器与字典组件联调用，可自行删除', 1, 1795615223, 1795615223);

-- -------------------------------------------------- fa_dict_item
CREATE TABLE IF NOT EXISTS `fa_dict_item` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `type_id` int(11) unsigned DEFAULT '0' COMMENT '字典类型ID',
  `label` varchar(50) DEFAULT '' COMMENT '显示文本',
  `value` varchar(50) DEFAULT '' COMMENT '存储值',
  `css_class` varchar(50) DEFAULT '' COMMENT '标签样式类名',
  `sort` int(11) unsigned DEFAULT '0' COMMENT '排序',
  `status` tinyint(1) unsigned DEFAULT '1' COMMENT '1=启用 0=禁用',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_dict_item_type_id` (`type_id`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COMMENT='字典项表';
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (1, 1, '启用', 1, 'layui-bg-green', 10, 1, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (2, 1, '禁用', 0, 'layui-bg-gray', 20, 1, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (3, 2, '是', 1, 'layui-bg-blue', 10, 1, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (4, 2, '否', 0, 'layui-bg-gray', 20, 1, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (5, 3, '目录', 0, 'layui-bg-orange', 10, 1, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (6, 3, '菜单', 1, 'layui-bg-green', 20, 1, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (7, 3, '按钮', 2, 'layui-bg-blue', 30, 1, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (8, 4, '明文', 0, 'layui-bg-gray', 10, 1, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (9, 4, '加密', 1, 'layui-bg-red', 20, 1, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (10, 5, '默认', 'default', 'layui-bg-blue', 10, 1, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (11, 5, '推荐', 'recommend', 'layui-bg-green', 20, 1, 1795615223, 1795615223);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (12, 5, '禁用', 'ban', 'layui-bg-gray', 30, 1, 1795615223, 1795615223);

-- -------------------------------------------------- fa_log
CREATE TABLE IF NOT EXISTS `fa_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `admin_id` int(11) unsigned DEFAULT '0' COMMENT '操作人ID',
  `admin_name` varchar(50) DEFAULT '' COMMENT '操作人账号',
  `app` varchar(50) DEFAULT '' COMMENT '应用名',
  `module` varchar(50) DEFAULT '' COMMENT '模块分组',
  `title` varchar(100) DEFAULT '' COMMENT '操作节点名称',
  `url` varchar(255) DEFAULT '' COMMENT '请求地址',
  `method` varchar(10) DEFAULT '' COMMENT '请求方式',
  `params` longtext COMMENT '请求参数JSON（敏感字段已脱敏）',
  `ip` varchar(64) DEFAULT '' COMMENT '操作IP',
  `ua` varchar(255) DEFAULT '' COMMENT 'User-Agent',
  `code` int(11) unsigned DEFAULT '0' COMMENT '响应业务码',
  `msg` varchar(255) DEFAULT '' COMMENT '响应提示',
  `duration` int(11) unsigned DEFAULT '0' COMMENT '耗时（毫秒）',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_log_create_time` (`create_time`),
  KEY `idx_log_admin_id` (`admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='后台操作日志表';

-- -------------------------------------------------- fa_login_log
CREATE TABLE IF NOT EXISTS `fa_login_log` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(50) DEFAULT '' COMMENT '登录账号',
  `ip` varchar(64) DEFAULT '' COMMENT '登录IP',
  `ua` varchar(255) DEFAULT '' COMMENT 'User-Agent',
  `status` tinyint(1) unsigned DEFAULT '1' COMMENT '1=成功 0=失败',
  `msg` varchar(255) DEFAULT '' COMMENT '结果说明',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_login_log_create_time` (`create_time`),
  KEY `idx_login_log_username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COMMENT='登录日志表';

-- -------------------------------------------------- fa_trash
CREATE TABLE IF NOT EXISTS `fa_trash` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `app` varchar(50) DEFAULT '' COMMENT '来源应用',
  `table_name` varchar(80) DEFAULT '' COMMENT '来源数据表（含前缀）',
  `pk` varchar(50) DEFAULT '' COMMENT '主键值',
  `data` longtext COMMENT '原始数据JSON',
  `admin_id` int(11) unsigned DEFAULT '0' COMMENT '操作人ID',
  `admin_name` varchar(50) DEFAULT '' COMMENT '操作人账号',
  `is_restored` tinyint(1) unsigned DEFAULT '0' COMMENT '1=已还原',
  `restore_time` int(11) unsigned DEFAULT '0' COMMENT '还原时间',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_trash_table_pk` (`table_name`,`pk`),
  KEY `idx_trash_create_time` (`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='回收站表';

-- -------------------------------------------------- fa_upload
CREATE TABLE IF NOT EXISTS `fa_upload` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `admin_id` int(11) unsigned DEFAULT '0' COMMENT '上传人ID',
  `app` varchar(50) DEFAULT '' COMMENT '所属应用',
  `module` varchar(50) DEFAULT '' COMMENT '业务模块',
  `origin_name` varchar(255) DEFAULT '' COMMENT '原始文件名',
  `save_name` varchar(255) DEFAULT '' COMMENT '存储文件名',
  `path` varchar(255) DEFAULT '' COMMENT '相对路径',
  `url` varchar(500) DEFAULT '' COMMENT '访问地址',
  `ext` varchar(20) DEFAULT '' COMMENT '扩展名',
  `size` int(11) unsigned DEFAULT '0' COMMENT '文件大小（字节）',
  `mime` varchar(100) DEFAULT '' COMMENT 'MIME 类型',
  `md5` varchar(32) DEFAULT '' COMMENT '文件MD5',
  `storage` varchar(20) DEFAULT 'local' COMMENT '存储方式，固定 local',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_upload_admin_id` (`admin_id`),
  KEY `idx_upload_md5` (`md5`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='上传记录表';

-- -------------------------------------------------- fa_api_token
CREATE TABLE IF NOT EXISTS `fa_api_token` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `client_id` varchar(64) DEFAULT '' COMMENT '客户端标识',
  `token` varchar(128) DEFAULT '' COMMENT '访问令牌',
  `refresh_token` varchar(128) DEFAULT '' COMMENT '刷新令牌',
  `admin_id` int(11) unsigned DEFAULT '0' COMMENT '关联管理员ID',
  `expire_time` int(11) unsigned DEFAULT '0' COMMENT '令牌过期时间',
  `refresh_expire_time` int(11) unsigned DEFAULT '0' COMMENT '刷新令牌过期时间',
  `status` tinyint(1) unsigned DEFAULT '1' COMMENT '1=有效 0=已失效',
  `ip` varchar(64) DEFAULT '' COMMENT '签发IP',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_api_token_token` (`token`),
  KEY `idx_api_token_client_id` (`client_id`),
  KEY `idx_api_token_expire_time` (`expire_time`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COMMENT='API 令牌表';

-- -------------------------------------------------- fa_api_log
CREATE TABLE IF NOT EXISTS `fa_api_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `client_id` varchar(64) DEFAULT '' COMMENT '客户端标识',
  `api` varchar(255) DEFAULT '' COMMENT '接口地址',
  `method` varchar(10) DEFAULT '' COMMENT '请求方式',
  `params` longtext COMMENT '请求参数JSON',
  `ip` varchar(64) DEFAULT '' COMMENT '来源IP',
  `code` int(11) unsigned DEFAULT '0' COMMENT '响应业务码',
  `msg` varchar(255) DEFAULT '' COMMENT '响应提示',
  `is_encrypt` tinyint(1) unsigned DEFAULT '0' COMMENT '1=加密请求',
  `duration` int(11) unsigned DEFAULT '0' COMMENT '耗时（毫秒）',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_api_log_create_time` (`create_time`),
  KEY `idx_api_log_client_id` (`client_id`)
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COMMENT='API 接口日志表';

SET FOREIGN_KEY_CHECKS = 1;
