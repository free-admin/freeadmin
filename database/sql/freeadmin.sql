/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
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

INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000001, 'CreateAdminTable', '2026-11-26 15:43:17', '2026-11-26 15:43:17', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000002, 'CreateRoleTable', '2026-11-26 15:43:17', '2026-11-26 15:43:17', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000003, 'CreateAdminRoleTable', '2026-11-26 15:43:17', '2026-11-26 15:43:17', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000004, 'CreateAuthNodeTable', '2026-11-26 15:43:17', '2026-11-26 15:43:17', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000005, 'CreateRoleNodeTable', '2026-11-26 15:43:17', '2026-11-26 15:43:17', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000006, 'CreateMenuTable', '2026-11-26 15:43:17', '2026-11-26 15:43:17', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000007, 'CreateAdminPrefTable', '2026-11-26 15:43:17', '2026-11-26 15:43:17', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000008, 'CreateConfigGroupTable', '2026-11-26 15:43:17', '2026-11-26 15:43:17', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000009, 'CreateConfigTable', '2026-11-26 15:43:17', '2026-11-26 15:43:18', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000010, 'CreateDictTypeTable', '2026-11-26 15:43:18', '2026-11-26 15:43:18', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000011, 'CreateDictItemTable', '2026-11-26 15:43:18', '2026-11-26 15:43:18', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000012, 'CreateLogTable', '2026-11-26 15:43:18', '2026-11-26 15:43:18', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000013, 'CreateLoginLogTable', '2026-11-26 15:43:18', '2026-11-26 15:43:18', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000014, 'CreateTrashTable', '2026-11-26 15:43:18', '2026-11-26 15:43:18', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000015, 'CreateUploadTable', '2026-11-26 15:43:18', '2026-11-26 15:43:18', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000016, 'CreateApiTokenTable', '2026-11-26 15:43:18', '2026-11-26 15:43:18', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261125000017, 'CreateApiLogTable', '2026-11-26 15:43:18', '2026-11-26 15:43:18', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261126000001, 'CreateDeptTable', '2026-11-26 15:43:18', '2026-11-26 15:43:18', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261126000002, 'AddAdminDeptToken', '2026-11-26 15:43:18', '2026-11-26 15:43:18', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261126000003, 'AddRoleDataScope', '2026-11-26 15:43:18', '2026-11-26 15:43:18', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261126000004, 'CreateRegionTable', '2026-11-26 15:43:18', '2026-11-26 15:43:18', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261126000005, 'CreateMessageTable', '2026-11-26 15:43:18', '2026-11-26 15:43:18', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261126000006, 'CreateSmsMailLogTable', '2026-11-26 15:43:18', '2026-11-26 15:43:18', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261126000007, 'CreateCrontabTable', '2026-11-26 15:43:18', '2026-11-26 15:43:18', 0);
INSERT IGNORE INTO `fa_migrations` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES (20261126000008, 'CreateSensitiveBackupTable', '2026-11-26 15:43:18', '2026-11-26 15:43:18', 0);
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
  `dept_id` int(11) unsigned DEFAULT '0' COMMENT '所属部门ID',
  `login_token` varchar(64) DEFAULT '' COMMENT '当前会话令牌（同账号踢下线）',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_admin_username` (`username`),
  KEY `idx_admin_delete_time` (`delete_time`),
  KEY `idx_admin_dept_id` (`dept_id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COMMENT='管理员表';

-- -------------------------------------------------- fa_role
CREATE TABLE IF NOT EXISTS `fa_role` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `pid` int(11) unsigned DEFAULT '0' COMMENT '上级角色（支持角色分组层级）',
  `app` varchar(50) DEFAULT 'admin' COMMENT '所属应用（角色按应用隔离，默认总后台）',
  `name` varchar(50) DEFAULT NULL COMMENT '角色名称',
  `remark` varchar(255) DEFAULT '' COMMENT '备注',
  `sort` int(11) unsigned DEFAULT '0' COMMENT '排序',
  `status` tinyint(1) unsigned DEFAULT '1' COMMENT '1=启用 0=禁用',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  `delete_time` int(11) unsigned DEFAULT NULL COMMENT '软删除时间',
  `data_scope` smallint(6) unsigned DEFAULT '0' COMMENT '数据范围 0=全部 1=本部门 2=本部门及下级 3=仅本人 4=自定义',
  `dept_ids` varchar(1000) DEFAULT '' COMMENT '自定义部门ID，逗号分隔',
  PRIMARY KEY (`id`),
  KEY `idx_role_pid` (`pid`),
  KEY `idx_role_app` (`app`),
  KEY `idx_role_delete_time` (`delete_time`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COMMENT='角色表';

INSERT IGNORE INTO `fa_role` (`id`, `pid`, `app`, `name`, `remark`, `sort`, `status`, `create_time`, `update_time`, `delete_time`, `data_scope`, `dept_ids`) VALUES (1, 0, 'admin', '系统运维', '负责管理员、角色、菜单、节点等系统模块维护', 10, 1, 1795678998, 1795678998, NULL, 0, '');
INSERT IGNORE INTO `fa_role` (`id`, `pid`, `app`, `name`, `remark`, `sort`, `status`, `create_time`, `update_time`, `delete_time`, `data_scope`, `dept_ids`) VALUES (2, 0, 'admin', '内容编辑', '仅可维护业务内容数据', 20, 1, 1795678998, 1795678998, NULL, 0, '');
INSERT IGNORE INTO `fa_role` (`id`, `pid`, `app`, `name`, `remark`, `sort`, `status`, `create_time`, `update_time`, `delete_time`, `data_scope`, `dept_ids`) VALUES (3, 0, 'admin', '只读审计', '仅可查看操作日志与接口日志', 30, 1, 1795678998, 1795678998, NULL, 0, '');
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
) ENGINE=InnoDB AUTO_INCREMENT=128 DEFAULT CHARSET=utf8mb4 COMMENT='权限节点表';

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
) ENGINE=InnoDB AUTO_INCREMENT=99 DEFAULT CHARSET=utf8mb4 COMMENT='菜单表';

INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (1, 0, 'admin', 1, '控制台', 'layui-icon-console', 'admin/index/console', 'admin/index/console', 10, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (2, 0, 'admin', 0, '权限管理', 'layui-icon-user', '', '', 20, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (3, 2, 'admin', 1, '管理员管理', 'layui-icon-username', 'admin/admin/index', 'admin/admin/index', 10, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (4, 3, 'admin', 2, '新增管理员', '', '', 'admin/admin/add', 11, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (5, 3, 'admin', 2, '编辑管理员', '', '', 'admin/admin/edit', 12, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (6, 3, 'admin', 2, '删除管理员', '', '', 'admin/admin/delete', 13, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (7, 3, 'admin', 2, '修改状态', '', '', 'admin/admin/status', 14, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (8, 3, 'admin', 2, '重置密码', '', '', 'admin/admin/reset_pwd', 15, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (9, 3, 'admin', 2, '登录日志', '', '', 'admin/admin/log', 16, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (10, 3, 'admin', 2, '强制下线', '', '', 'admin/admin/kick', 17, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (11, 2, 'admin', 1, '部门管理', 'layui-icon-component', 'admin/dept/index', 'admin/dept/index', 15, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (12, 11, 'admin', 2, '新增部门', '', '', 'admin/dept/add', 1, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (13, 11, 'admin', 2, '编辑部门', '', '', 'admin/dept/edit', 2, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (14, 11, 'admin', 2, '删除部门', '', '', 'admin/dept/delete', 3, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (15, 11, 'admin', 2, '修改状态', '', '', 'admin/dept/status', 4, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (16, 2, 'admin', 1, '角色管理', 'layui-icon-group', 'admin/role/index', 'admin/role/index', 20, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (17, 16, 'admin', 2, '新增角色', '', '', 'admin/role/add', 21, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (18, 16, 'admin', 2, '编辑角色', '', '', 'admin/role/edit', 22, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (19, 16, 'admin', 2, '删除角色', '', '', 'admin/role/delete', 23, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (20, 16, 'admin', 2, '修改状态', '', '', 'admin/role/status', 24, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (21, 16, 'admin', 2, '权限分配', '', '', 'admin/role/auth', 25, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (22, 2, 'admin', 1, '菜单管理', 'layui-icon-read', 'admin/menu/index', 'admin/menu/index', 30, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (23, 22, 'admin', 2, '新增菜单', '', '', 'admin/menu/add', 31, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (24, 22, 'admin', 2, '编辑菜单', '', '', 'admin/menu/edit', 32, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (25, 22, 'admin', 2, '删除菜单', '', '', 'admin/menu/delete', 33, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (26, 22, 'admin', 2, '排序保存', '', '', 'admin/menu/sort', 34, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (27, 2, 'admin', 1, '权限节点', 'layui-icon-auz', 'admin/node/index', 'admin/node/index', 40, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (28, 27, 'admin', 2, '扫描节点', '', '', 'admin/node/scan', 41, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (29, 27, 'admin', 2, '编辑节点', '', '', 'admin/node/edit', 42, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (30, 27, 'admin', 2, '删除节点', '', '', 'admin/node/delete', 43, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (31, 27, 'admin', 2, '修改状态', '', '', 'admin/node/status', 44, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (32, 0, 'admin', 0, '系统管理', 'layui-icon-set', '', '', 30, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (33, 32, 'admin', 1, '系统配置', 'layui-icon-slider', 'admin/config/index', 'admin/config/index', 10, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (34, 33, 'admin', 2, '保存配置', '', '', 'admin/config/save', 11, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (35, 33, 'admin', 2, '分组管理', '', '', 'admin/config/group', 12, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (36, 33, 'admin', 2, '新增配置', '', '', 'admin/config/add', 13, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (37, 33, 'admin', 2, '编辑配置', '', '', 'admin/config/edit', 14, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (38, 33, 'admin', 2, '删除配置', '', '', 'admin/config/delete', 15, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (39, 32, 'admin', 1, '数据字典', 'layui-icon-note', 'admin/dict/index', 'admin/dict/index', 20, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (40, 39, 'admin', 2, '字典项管理', '', '', 'admin/dict/item', 21, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (41, 39, 'admin', 2, '新增类型', '', '', 'admin/dict/type_add', 22, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (42, 39, 'admin', 2, '编辑类型', '', '', 'admin/dict/type_edit', 23, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (43, 39, 'admin', 2, '删除类型', '', '', 'admin/dict/type_delete', 24, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (44, 39, 'admin', 2, '新增字典项', '', '', 'admin/dict/item_add', 25, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (45, 39, 'admin', 2, '编辑字典项', '', '', 'admin/dict/item_edit', 26, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (46, 39, 'admin', 2, '删除字典项', '', '', 'admin/dict/item_delete', 27, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (47, 32, 'admin', 1, '文件上传', 'layui-icon-upload-drag', 'admin/upload/index', 'admin/upload/index', 30, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (48, 47, 'admin', 2, '删除文件', '', '', 'admin/upload/remove', 31, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (49, 32, 'admin', 1, '回收站', 'layui-icon-delete', 'admin/trash/index', 'admin/trash/index', 40, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (50, 49, 'admin', 2, '还原数据', '', '', 'admin/trash/restore', 41, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (51, 49, 'admin', 2, '彻底删除', '', '', 'admin/trash/delete', 42, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (52, 49, 'admin', 2, '清空数据表', '', '', 'admin/trash/clear', 43, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (53, 32, 'admin', 1, '操作日志', 'layui-icon-log', 'admin/log/index', 'admin/log/index', 50, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (54, 53, 'admin', 2, '日志详情', '', '', 'admin/log/detail', 51, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (55, 53, 'admin', 2, '导出日志', '', '', 'admin/log/export', 52, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (56, 53, 'admin', 2, '清理日志', '', '', 'admin/log/clear', 53, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (57, 32, 'admin', 1, '接口日志', 'layui-icon-console', 'admin/log/api', 'admin/log/api', 60, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (58, 32, 'admin', 1, '区域数据', 'layui-icon-location', 'admin/region/index', 'admin/region/index', 70, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (59, 58, 'admin', 2, '导入区域', '', '', 'admin/region/import', 1, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (60, 58, 'admin', 2, '新增区域', '', '', 'admin/region/add', 2, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (61, 58, 'admin', 2, '编辑区域', '', '', 'admin/region/edit', 3, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (62, 58, 'admin', 2, '删除区域', '', '', 'admin/region/delete', 4, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (63, 58, 'admin', 2, '区域子级', '', '', 'admin/region/children', 5, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (64, 32, 'admin', 1, '敏感词库', 'layui-icon-vercode', 'admin/sensitive/index', 'admin/sensitive/index', 71, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (65, 64, 'admin', 2, '新增敏感词', '', '', 'admin/sensitive/add', 1, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (66, 64, 'admin', 2, '编辑敏感词', '', '', 'admin/sensitive/edit', 2, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (67, 64, 'admin', 2, '删除敏感词', '', '', 'admin/sensitive/delete', 3, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (68, 64, 'admin', 2, '批量导入', '', '', 'admin/sensitive/import', 4, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (69, 32, 'admin', 1, '定时任务', 'layui-icon-time', 'admin/crontab/index', 'admin/crontab/index', 72, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (70, 69, 'admin', 2, '新增任务', '', '', 'admin/crontab/add', 1, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (71, 69, 'admin', 2, '编辑任务', '', '', 'admin/crontab/edit', 2, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (72, 69, 'admin', 2, '删除任务', '', '', 'admin/crontab/delete', 3, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (73, 69, 'admin', 2, '立即执行', '', '', 'admin/crontab/run', 4, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (74, 69, 'admin', 2, '执行日志', '', '', 'admin/crontab/logs', 5, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (75, 32, 'admin', 1, '数据备份', 'layui-icon-download-circle', 'admin/backup/index', 'admin/backup/index', 73, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (76, 75, 'admin', 2, '创建备份', '', '', 'admin/backup/create', 1, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (77, 75, 'admin', 2, '下载备份', '', '', 'admin/backup/download', 2, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (78, 75, 'admin', 2, '还原备份', '', '', 'admin/backup/restore', 3, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (79, 75, 'admin', 2, '删除备份', '', '', 'admin/backup/delete', 4, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (80, 0, 'admin', 0, '消息中心', 'layui-icon-notice', '', '', 35, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (81, 80, 'admin', 1, '我的消息', 'layui-icon-email', 'admin/message/index', 'admin/message/index', 10, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (82, 81, 'admin', 2, '消息详情', '', '', 'admin/message/detail', 1, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (83, 81, 'admin', 2, '标记已读', '', '', 'admin/message/read', 2, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (84, 81, 'admin', 2, '全部已读', '', '', 'admin/message/read_all', 3, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (85, 81, 'admin', 2, '删除消息', '', '', 'admin/message/delete', 4, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (86, 80, 'admin', 1, '发送消息', 'layui-icon-release', 'admin/message/send', 'admin/message/send', 20, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (87, 80, 'admin', 1, '短信记录', 'layui-icon-cellphone', 'admin/sms/log', 'admin/sms/log', 30, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (88, 87, 'admin', 2, '测试发送', '', '', 'admin/sms/send_test', 1, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (89, 80, 'admin', 1, '邮件记录', 'layui-icon-email', 'admin/mail/log', 'admin/mail/log', 40, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (90, 89, 'admin', 2, '测试发送', '', '', 'admin/mail/send_test', 1, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (91, 0, 'admin', 0, '接口服务', 'layui-icon-transfer', '', '', 40, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (92, 91, 'api', 1, '接口文档', 'layui-icon-template-1', 'api/v1/doc/index', 'api/doc/index', 10, 1, 1, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (93, 0, 'admin', 0, '个人中心', 'layui-icon-my', '', '', 90, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (94, 93, 'admin', 1, '基本资料', 'layui-icon-username', 'admin/profile/index', 'admin/profile/index', 10, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (95, 93, 'admin', 1, '布局设置', 'layui-icon-screen-full', 'admin/layout/index', 'admin/layout/index', 20, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (96, 32, 'admin', 1, '代码生成', 'layui-icon-code-circle', 'admin/build/index', 'admin/build/index', 74, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (97, 96, 'admin', 2, '数据表清单', '', '', 'admin/build/tables', 1, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (98, 96, 'admin', 2, '生成 CRUD', '', '', 'admin/build/generate', 2, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (99, 96, 'admin', 2, '应用列表', '', '', 'admin/build/apps', 3, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (100, 96, 'admin', 2, '生成应用', '', '', 'admin/build/app_generate', 4, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (101, 96, 'admin', 2, '删除应用', '', '', 'admin/build/app_delete', 5, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (102, 0, 'admin', 0, '微信管理', 'layui-icon-login-wechat', '', '', 36, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (103, 102, 'admin', 1, '公众号/小程序', 'layui-icon-login-wechat', 'admin/wechat/index', 'admin/wechat/index', 10, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (104, 103, 'admin', 2, '新增账号', '', '', 'admin/wechat/add', 1, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (105, 103, 'admin', 2, '编辑账号', '', '', 'admin/wechat/edit', 2, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (106, 103, 'admin', 2, '删除账号', '', '', 'admin/wechat/delete', 3, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (107, 103, 'admin', 2, '修改状态', '', '', 'admin/wechat/status', 4, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (108, 103, 'admin', 2, '连接检测', '', '', 'admin/wechat/test', 5, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (109, 103, 'admin', 2, '同步粉丝', '', '', 'admin/wechat/sync_fans', 6, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (110, 103, 'admin', 2, '自定义菜单', '', '', 'admin/wechat/menu', 7, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (111, 103, 'admin', 2, '接口调试', '', '', 'admin/wechat/api', 8, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (112, 102, 'admin', 1, '粉丝管理', 'layui-icon-friends', 'admin/fans/index', 'admin/fans/index', 20, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (113, 112, 'admin', 2, '同步粉丝', '', '', 'admin/fans/sync', 1, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (114, 112, 'admin', 2, '修改备注', '', '', 'admin/fans/remark', 2, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (115, 112, 'admin', 2, '删除粉丝', '', '', 'admin/fans/delete', 3, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (116, 102, 'admin', 1, '会员管理', 'layui-icon-username', 'admin/member/index', 'admin/member/index', 30, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (117, 116, 'admin', 2, '编辑会员', '', '', 'admin/member/edit', 1, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (118, 116, 'admin', 2, '修改状态', '', '', 'admin/member/status', 2, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (119, 116, 'admin', 2, '重置密码', '', '', 'admin/member/reset_pwd', 3, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (120, 116, 'admin', 2, '删除会员', '', '', 'admin/member/delete', 4, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (121, 116, 'admin', 2, '登录令牌', '', '', 'admin/member/tokens', 5, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (122, 116, 'admin', 2, '令牌下线', '', '', 'admin/member/revoke', 6, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (123, 91, 'admin', 1, '接口管理', 'layui-icon-set', 'admin/api_build/index', 'admin/apibuild/index', 5, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (124, 123, 'admin', 2, '接口清单', '', '', 'admin/apibuild/endpoints', 1, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (125, 123, 'admin', 2, '数据表字段', '', '', 'admin/apibuild/fields', 2, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (126, 123, 'admin', 2, '联查字段', '', '', 'admin/apibuild/join_table', 3, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (127, 123, 'admin', 2, '生成接口', '', '', 'admin/apibuild/generate', 4, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (128, 96, 'admin', 2, '数据表字段', '', '', 'admin/build/fields', 6, 1, 0, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_menu` (`id`, `pid`, `app`, `type`, `title`, `icon`, `url`, `node_sign`, `sort`, `status`, `target`, `create_time`, `update_time`) VALUES (129, 96, 'admin', 2, '联查字段', '', '', 'admin/build/join_table', 7, 1, 0, 1795678999, 1795678999);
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
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COMMENT='管理员个性化配置表（布局偏好按管理员独立保存）';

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
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COMMENT='系统配置分组表';

INSERT IGNORE INTO `fa_config_group` (`id`, `name`, `code`, `icon`, `sort`, `create_time`, `update_time`) VALUES (1, '站点设置', 'site', 'layui-icon-home', 10, 1795678998, NULL);
INSERT IGNORE INTO `fa_config_group` (`id`, `name`, `code`, `icon`, `sort`, `create_time`, `update_time`) VALUES (2, '系统参数', 'system', 'layui-icon-set', 20, 1795678998, NULL);
INSERT IGNORE INTO `fa_config_group` (`id`, `name`, `code`, `icon`, `sort`, `create_time`, `update_time`) VALUES (4, '接口设置', 'api', 'layui-icon-transfer', 40, 1795678998, NULL);
INSERT IGNORE INTO `fa_config_group` (`id`, `name`, `code`, `icon`, `sort`, `create_time`, `update_time`) VALUES (5, '安全设置', 'safe', 'layui-icon-vercode', 50, 1795678998, NULL);
INSERT IGNORE INTO `fa_config_group` (`id`, `name`, `code`, `icon`, `sort`, `create_time`, `update_time`) VALUES (6, '短信设置', 'sms', 'layui-icon-cellphone', 60, 1795678998, NULL);
INSERT IGNORE INTO `fa_config_group` (`id`, `name`, `code`, `icon`, `sort`, `create_time`, `update_time`) VALUES (7, '邮件设置', 'mail', 'layui-icon-email', 70, 1795678998, NULL);
INSERT IGNORE INTO `fa_config_group` (`id`, `name`, `code`, `icon`, `sort`, `create_time`, `update_time`) VALUES (8, '存储设置', 'storage', 'layui-icon-cloud', 80, 1795678998, NULL);
-- -------------------------------------------------- fa_config
CREATE TABLE IF NOT EXISTS `fa_config` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `group_id` int(11) unsigned DEFAULT '0' COMMENT '分组ID',
  `code` varchar(80) DEFAULT '' COMMENT '配置标识',
  `title` varchar(80) DEFAULT '' COMMENT '配置名称',
  `type` varchar(20) DEFAULT 'text' COMMENT 'text/textarea/number/switch/select/radio/image/file/secret',
  `value` text COMMENT '配置值',
  `options` text COMMENT '选项JSON，select 类型使用',
  `tip` varchar(255) DEFAULT '' COMMENT '填写提示',
  `sort` int(11) unsigned DEFAULT '0' COMMENT '排序',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_config_code` (`code`),
  KEY `idx_config_group_id` (`group_id`)
) ENGINE=InnoDB AUTO_INCREMENT=62 DEFAULT CHARSET=utf8mb4 COMMENT='系统配置项表';

INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (1, 1, 'site_name', '站点名称', 'text', 'FreeAdmin', '', '显示在登录页与后台顶部', 10, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (2, 1, 'site_logo', '站点 Logo', 'image', '', '', '建议尺寸 120x32，留空显示文字', 20, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (3, 1, 'site_copyright', '版权信息', 'text', 'Copyright © FreeAdmin', '', '后台底部展示', 30, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (4, 2, 'page_size', '列表默认每页条数', 'number', '20', '', '表格接口未传 limit 时使用', 10, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (5, 2, 'login_captcha', '登录验证码', 'switch', '1', '', '1=开启图形验证码', 20, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (9, 8, 'upload_allow_ext', '允许类型', 'text', 'jpg,jpeg,png,gif,webp,bmp,ico,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,zip,rar,7z,mp3,mp4', '', '英文逗号分隔，可执行后缀永久禁止', 20, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (8, 8, 'upload_max_size', '允许大小', 'number', '10240', '', '单位 KB，设置允许上传大小，0 表示使用系统默认值', 30, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (10, 4, 'api.aes_key', 'AES-256 密钥', 'text', '', '', '必须 32 字节；留空则读取 .env 的 SECURITY.AES_KEY，后台保存将加密入库', 10, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (11, 4, 'api.sign_secret', '签名密钥', 'text', '', '', 'HMAC-SHA256 密钥；留空则读取 .env 的 SECURITY.SIGN_SECRET', 20, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (12, 4, 'api_clients', 'API 客户端', 'textarea', '[{\"client_id\":\"freeadmin_client\",\"client_secret\":\"freeadmin_secret_123456\",\"remark\":\"默认联调客户端\"}]', '', 'JSON 数组，与 config/freeadmin.php 的 api.clients 合并生效', 30, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (13, 4, 'api_rate_limit', '接口限流', 'switch', '1', '', '1=开启 API 访问频率限制', 40, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (14, 4, 'api_rate_max', '限流次数', 'number', '120', '', '每个时间窗口内允许的最大请求数', 50, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (15, 4, 'api_rate_window', '限流窗口（秒）', 'number', '60', '', '默认 60 秒', 60, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (16, 5, 'login_single', '同账号踢下线', 'switch', '1', '', '1=同一账号新登录后旧会话立即失效', 10, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (17, 5, 'sensitive_mode', '敏感词处理', 'select', 'block', '[\"block\",\"replace\"]', 'block=命中即拒绝提交，replace=自动替换', 20, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (18, 5, 'sensitive_replace', '默认替换字符', 'text', '***', '', 'replace 模式下使用', 30, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (19, 6, 'sms_driver', '短信驱动', 'radio', 'aliyun', '{\"log\":\"日志（调试）\",\"aliyun\":\"阿里云短信\",\"tencent\":\"腾讯云短信\",\"huawei\":\"华为云短信\",\"jd\":\"京东云短信\",\"nowapi\":\"NowAPI 短信\"}', '默认阿里云短信；选择服务商后填写该服务商需要的参数', 10, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (20, 6, 'sms_sign', '短信签名', 'text', '', '', '阿里云/腾讯云/华为云控制台审核通过的签名内容', 20, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (21, 6, 'sms_aliyun_key', '公钥信息', 'text', '', '', '例子：LTAI5tXXXXXXXXXXXXXX（AccessKey ID）', 30, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (22, 6, 'sms_aliyun_secret', '私钥信息', 'secret', '', '', 'AccessKey Secret，保存时自动加密存储', 40, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (23, 6, 'sms_aliyun_region', '服务地域', 'text', 'cn-hangzhou', '', '例子：cn-hangzhou', 50, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (39, 6, 'sms_tencent_app_id', '应用 ID', 'text', '', '', '例子：1400xxxxxx（SdkAppId）', 60, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (40, 6, 'sms_tencent_secret_id', '公钥信息', 'text', '', '', '例子：AKIDXXXXXXXXXXXXXXXXXXXX（SecretId）', 70, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (41, 6, 'sms_tencent_secret_key', '私钥信息', 'secret', '', '', 'SecretKey，保存时自动加密存储', 80, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (42, 6, 'sms_tencent_region', '服务地域', 'text', 'ap-guangzhou', '', '例子：ap-guangzhou', 90, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (43, 6, 'sms_huawei_app_key', '公钥信息', 'text', '', '', '例子：华为云消息服务应用 AppKey', 100, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (44, 6, 'sms_huawei_app_secret', '私钥信息', 'secret', '', '', 'AppSecret，保存时自动加密存储', 110, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (45, 6, 'sms_huawei_channel', '通道号', 'text', '', '', '国内短信通道号（from），如 +86137xxxxxxx', 120, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (46, 6, 'sms_huawei_endpoint', '接入地址', 'text', 'https://smsapi.cn-north-4.myhuaweicloud.com', '', '不同区域接入地址不同，以控制台为准', 130, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (47, 6, 'sms_jd_access_key', '公钥信息', 'text', '', '', '例子：京东云访问密钥 AccessKey', 140, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (48, 6, 'sms_jd_secret_key', '私钥信息', 'secret', '', '', 'SecretKey，保存时自动加密存储', 150, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (49, 6, 'sms_jd_sign_id', '签名 ID', 'text', '', '', '短信控制台审核通过的签名 ID', 160, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (50, 6, 'sms_jd_region', '服务地域', 'text', 'cn-north-1', '', '例子：cn-north-1', 170, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (51, 6, 'sms_nowapi_appkey', '公钥信息', 'text', '', '', 'NowAPI 应用 AppKey', 180, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (52, 6, 'sms_nowapi_sign', '接口签名', 'secret', '', '', '接口签名 sign，保存时自动加密存储', 190, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (24, 7, 'mail_host', 'SMTP 主机', 'text', '', '', '如 smtp.example.com', 10, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (25, 7, 'mail_port', 'SMTP 端口', 'number', '465', '', 'SSL 常用 465，STARTTLS 常用 587', 20, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (26, 7, 'mail_secure', '加密方式', 'select', 'ssl', '[\"ssl\",\"tls\",\"none\"]', 'ssl=直接 TLS 连接，tls=STARTTLS', 30, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (27, 7, 'mail_user', 'SMTP 账号', 'text', '', '', '完整邮箱地址', 40, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (28, 7, 'mail_pass', 'SMTP 密码', 'text', '', '', '授权码，保存时自动加密', 50, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (29, 7, 'mail_from', '发件人', 'text', '', '', '留空则使用 SMTP 账号', 60, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (30, 7, 'mail_from_name', '发件人名称', 'text', 'FreeAdmin', '', '', 70, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (31, 8, 'storage_driver', '存储方式', 'radio', 'local', '{\"local\":\"本地存储\",\"oss\":\"阿里云 OSS\",\"cos\":\"腾讯云 COS\",\"qiniu\":\"七牛云 Kodo\"}', '默认本地存储；选择云厂商后填写该服务商需要的参数', 10, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (37, 8, 'oss_prefix', '对象前缀', 'text', 'uploads', '', '云存储共用的对象目录，如 uploads', 31, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (38, 8, 'oss_ssl', 'HTTPS', 'switch', '1', '', '1=云存储统一使用 https 访问', 32, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (34, 8, 'oss_access_key', '公钥信息', 'text', '', '', '例子：LTAI5tXXXXXXXXXXXXXX（AccessKeyId）', 40, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (35, 8, 'oss_secret', '私钥信息', 'secret', '', '', 'AccessKeySecret，保存时自动加密存储', 50, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (32, 8, 'oss_endpoint', '数据中心', 'text', '', '', '例子：https://oss-cn-shenzhen.aliyuncs.com', 60, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (33, 8, 'oss_bucket', '空间名称', 'text', '', '', '例子：easy-admin', 70, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (36, 8, 'oss_domain', '访问域名', 'text', '', '', '例子：easy-admin.oss-cn-shenzhen.aliyuncs.com，留空则用 Bucket 默认域名', 80, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (55, 8, 'cos_secret_id', '公钥信息', 'text', '', '', '例子：AKIDXXXXXXXXXXXXXXXXXXXX（SecretId）', 90, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (56, 8, 'cos_secret_key', '私钥信息', 'secret', '', '', 'SecretKey，保存时自动加密存储', 100, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (54, 8, 'cos_region', '存储地域', 'text', '', '', '例子：ap-guangzhou', 110, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (53, 8, 'cos_bucket', '存储桶名称', 'text', '', '', '例子：easyadmin-1251997243（含 APPID）', 120, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (57, 8, 'cos_domain', '访问域名', 'text', '', '', '例子：https://easyadmin-1251997243.cos.ap-guangzhou.myqcloud.com，留空用默认域名', 130, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (59, 8, 'qiniu_access_key', '公钥信息', 'text', '', '', '个人中心密钥管理里的 AccessKey', 140, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (60, 8, 'qiniu_secret_key', '私钥信息', 'secret', '', '', 'SecretKey，保存时自动加密存储', 150, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (58, 8, 'qiniu_bucket', '空间名称', 'text', '', '', '存储空间名称', 160, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (61, 8, 'qiniu_domain', '访问域名', 'text', '', '', '必填，存储空间绑定的 CDN 域名，如 https://cdn.example.com', 170, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_config` (`id`, `group_id`, `code`, `title`, `type`, `value`, `options`, `tip`, `sort`, `create_time`, `update_time`) VALUES (62, 6, 'sms_code_template', '验证码模板', 'text', '', '', '客户端短信验证码使用的模板 ID / 模板编码，模板参数为 code，留空仅日志驱动可发送', 200, 1795678998, 1795678998);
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

INSERT IGNORE INTO `fa_dict_type` (`id`, `name`, `code`, `remark`, `status`, `create_time`, `update_time`) VALUES (1, '通用状态', 'status', '框架内置：列表开关、标签渲染通用字典', 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_dict_type` (`id`, `name`, `code`, `remark`, `status`, `create_time`, `update_time`) VALUES (2, '是/否', 'yesno', '布尔型展示字典', 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_dict_type` (`id`, `name`, `code`, `remark`, `status`, `create_time`, `update_time`) VALUES (3, '菜单类型', 'menu_type', '菜单管理页类型列标签', 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_dict_type` (`id`, `name`, `code`, `remark`, `status`, `create_time`, `update_time`) VALUES (4, '接口加密方式', 'api_encrypt', '接口日志页展示是否加密', 1, 1795678998, 1795678998);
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

INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (1, 1, '启用', '1', 'layui-bg-green', 10, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (2, 1, '禁用', '0', 'layui-bg-gray', 20, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (3, 2, '是', '1', 'layui-bg-blue', 10, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (4, 2, '否', '0', 'layui-bg-gray', 20, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (5, 3, '目录', '0', 'layui-bg-orange', 10, 1, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (6, 3, '菜单', '1', 'layui-bg-green', 20, 1, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (7, 3, '按钮', '2', 'layui-bg-blue', 30, 1, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (8, 4, '明文', '0', 'layui-bg-gray', 10, 1, 1795678999, 1795678999);
INSERT IGNORE INTO `fa_dict_item` (`id`, `type_id`, `label`, `value`, `css_class`, `sort`, `status`, `create_time`, `update_time`) VALUES (9, 4, '加密', '1', 'layui-bg-red', 20, 1, 1795678999, 1795678999);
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='登录日志表';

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
  `storage` varchar(20) DEFAULT 'local' COMMENT '存储方式：local / oss / cos / qiniu',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='API 令牌表';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='API 接口日志表';

-- -------------------------------------------------- fa_dept
CREATE TABLE IF NOT EXISTS `fa_dept` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `pid` int(11) unsigned DEFAULT '0' COMMENT '上级部门ID，0=顶级',
  `name` varchar(50) DEFAULT NULL COMMENT '部门名称',
  `code` varchar(50) DEFAULT '' COMMENT '部门编码',
  `leader` varchar(50) DEFAULT '' COMMENT '负责人',
  `phone` varchar(20) DEFAULT '' COMMENT '联系电话',
  `sort` int(11) unsigned DEFAULT '0' COMMENT '排序，越大越靠前',
  `status` tinyint(1) DEFAULT '1' COMMENT '1=启用 0=禁用',
  `remark` varchar(255) DEFAULT '' COMMENT '备注',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  `delete_time` int(11) unsigned DEFAULT NULL COMMENT '软删除时间',
  PRIMARY KEY (`id`),
  KEY `idx_dept_pid` (`pid`),
  KEY `idx_dept_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='部门表';

-- -------------------------------------------------- fa_region
CREATE TABLE IF NOT EXISTS `fa_region` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `pid` int(11) unsigned DEFAULT '0' COMMENT '父级ID，0=省级',
  `name` varchar(50) DEFAULT NULL COMMENT '名称',
  `code` varchar(20) DEFAULT '' COMMENT '行政区划编码',
  `level` tinyint(1) DEFAULT '1' COMMENT '1=省 2=市 3=区县',
  `sort` int(11) unsigned DEFAULT '0' COMMENT '排序',
  `status` tinyint(1) DEFAULT '1' COMMENT '1=启用 0=禁用',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_region_code` (`code`),
  KEY `idx_region_pid` (`pid`)
) ENGINE=InnoDB AUTO_INCREMENT=35 DEFAULT CHARSET=utf8mb4 COMMENT='省市区数据表';

INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (1, 0, '北京市', '110000', 1, 10, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (2, 0, '天津市', '120000', 1, 20, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (3, 0, '河北省', '130000', 1, 30, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (4, 0, '山西省', '140000', 1, 40, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (5, 0, '内蒙古自治区', '150000', 1, 50, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (6, 0, '辽宁省', '210000', 1, 60, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (7, 0, '吉林省', '220000', 1, 70, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (8, 0, '黑龙江省', '230000', 1, 80, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (9, 0, '上海市', '310000', 1, 90, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (10, 0, '江苏省', '320000', 1, 100, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (11, 0, '浙江省', '330000', 1, 110, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (12, 0, '安徽省', '340000', 1, 120, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (13, 0, '福建省', '350000', 1, 130, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (14, 0, '江西省', '360000', 1, 140, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (15, 0, '山东省', '370000', 1, 150, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (16, 0, '河南省', '410000', 1, 160, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (17, 0, '湖北省', '420000', 1, 170, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (18, 0, '湖南省', '430000', 1, 180, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (19, 0, '广东省', '440000', 1, 190, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (20, 0, '广西壮族自治区', '450000', 1, 200, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (21, 0, '海南省', '460000', 1, 210, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (22, 0, '重庆市', '500000', 1, 220, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (23, 0, '四川省', '510000', 1, 230, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (24, 0, '贵州省', '520000', 1, 240, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (25, 0, '云南省', '530000', 1, 250, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (26, 0, '西藏自治区', '540000', 1, 260, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (27, 0, '陕西省', '610000', 1, 270, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (28, 0, '甘肃省', '620000', 1, 280, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (29, 0, '青海省', '630000', 1, 290, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (30, 0, '宁夏回族自治区', '640000', 1, 300, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (31, 0, '新疆维吾尔自治区', '650000', 1, 310, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (32, 0, '台湾省', '710000', 1, 320, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (33, 0, '香港特别行政区', '810000', 1, 330, 1, 1795678998, 1795678998);
INSERT IGNORE INTO `fa_region` (`id`, `pid`, `name`, `code`, `level`, `sort`, `status`, `create_time`, `update_time`) VALUES (34, 0, '澳门特别行政区', '820000', 1, 340, 1, 1795678998, 1795678998);
-- -------------------------------------------------- fa_message
CREATE TABLE IF NOT EXISTS `fa_message` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `sender_id` int(11) unsigned DEFAULT '0' COMMENT '发送人ID，0=系统',
  `receiver_id` int(11) unsigned DEFAULT '0' COMMENT '接收人ID',
  `title` varchar(100) DEFAULT NULL COMMENT '标题',
  `content` text COMMENT '内容（Markdown）',
  `type` smallint(6) unsigned DEFAULT '1' COMMENT '1=系统 2=公告 3=任务',
  `is_read` tinyint(1) DEFAULT '0' COMMENT '1=已读',
  `read_time` int(11) unsigned DEFAULT '0' COMMENT '阅读时间',
  `link` varchar(255) DEFAULT '' COMMENT '跳转地址',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  `delete_time` int(11) unsigned DEFAULT NULL COMMENT '软删除时间',
  PRIMARY KEY (`id`),
  KEY `idx_message_receiver_read` (`receiver_id`,`is_read`),
  KEY `idx_message_sender` (`sender_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='站内消息表';

-- -------------------------------------------------- fa_sms_log
CREATE TABLE IF NOT EXISTS `fa_sms_log` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `mobile` varchar(20) DEFAULT NULL COMMENT '手机号',
  `driver` varchar(20) DEFAULT '' COMMENT '驱动 log/aliyun/custom',
  `scene` varchar(50) DEFAULT '' COMMENT '业务场景/模板标识',
  `params` text COMMENT '模板参数 JSON',
  `content` varchar(500) DEFAULT '' COMMENT '发送内容或摘要',
  `status` tinyint(1) DEFAULT '0' COMMENT '1=成功 0=失败',
  `result` varchar(500) DEFAULT '' COMMENT '网关返回/错误信息',
  `admin_id` int(11) unsigned DEFAULT '0' COMMENT '操作人',
  `ip` varchar(64) DEFAULT '' COMMENT '来源IP',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  PRIMARY KEY (`id`),
  KEY `idx_sms_log_mobile` (`mobile`),
  KEY `idx_sms_log_time` (`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='短信发送日志';

-- -------------------------------------------------- fa_mail_log
CREATE TABLE IF NOT EXISTS `fa_mail_log` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `to_addr` varchar(255) DEFAULT NULL COMMENT '收件人',
  `subject` varchar(255) DEFAULT '' COMMENT '主题',
  `scene` varchar(50) DEFAULT '' COMMENT '业务场景',
  `content` text COMMENT '正文（HTML）',
  `status` tinyint(1) DEFAULT '0' COMMENT '1=成功 0=失败',
  `error` varchar(500) DEFAULT '' COMMENT '失败原因',
  `admin_id` int(11) unsigned DEFAULT '0' COMMENT '操作人',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  PRIMARY KEY (`id`),
  KEY `idx_mail_log_to` (`to_addr`),
  KEY `idx_mail_log_time` (`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='邮件发送日志';

-- -------------------------------------------------- fa_crontab
CREATE TABLE IF NOT EXISTS `fa_crontab` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) DEFAULT NULL COMMENT '任务名称',
  `task` varchar(500) DEFAULT NULL COMMENT '执行目标：命令 或 类@方法',
  `cron` varchar(100) DEFAULT '* * * * *' COMMENT 'cron 表达式',
  `status` tinyint(1) DEFAULT '1' COMMENT '1=启用 0=停用',
  `last_run` int(11) unsigned DEFAULT '0' COMMENT '上次执行时间',
  `next_run` int(11) unsigned DEFAULT '0' COMMENT '下次执行时间',
  `run_count` int(11) unsigned DEFAULT '0' COMMENT '执行次数',
  `fail_count` int(11) unsigned DEFAULT '0' COMMENT '失败次数',
  `remark` varchar(255) DEFAULT '' COMMENT '备注',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_crontab_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='定时任务表';

-- -------------------------------------------------- fa_crontab_log
CREATE TABLE IF NOT EXISTS `fa_crontab_log` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `crontab_id` int(11) unsigned DEFAULT '0' COMMENT '任务ID',
  `start_time` int(11) unsigned DEFAULT '0' COMMENT '开始时间',
  `end_time` int(11) unsigned DEFAULT '0' COMMENT '结束时间',
  `duration` int(11) unsigned DEFAULT '0' COMMENT '耗时毫秒',
  `status` tinyint(1) DEFAULT '0' COMMENT '1=成功 0=失败',
  `output` text COMMENT '输出/错误信息',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  PRIMARY KEY (`id`),
  KEY `idx_crontab_log_task` (`crontab_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='定时任务执行日志';

-- -------------------------------------------------- fa_sensitive_word
CREATE TABLE IF NOT EXISTS `fa_sensitive_word` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `word` varchar(100) DEFAULT NULL COMMENT '敏感词',
  `replace_with` varchar(50) DEFAULT '***' COMMENT '替换文本',
  `status` tinyint(1) DEFAULT '1' COMMENT '1=启用 0=停用',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_sensitive_word` (`word`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='敏感词库';

-- -------------------------------------------------- fa_backup
CREATE TABLE IF NOT EXISTS `fa_backup` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `filename` varchar(255) DEFAULT NULL COMMENT '备份文件名',
  `size` int(11) unsigned DEFAULT '0' COMMENT '文件大小（字节）',
  `tables` int(11) unsigned DEFAULT '0' COMMENT '表数量',
  `admin_id` int(11) unsigned DEFAULT '0' COMMENT '操作人',
  `remark` varchar(255) DEFAULT '' COMMENT '备注',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  PRIMARY KEY (`id`),
  KEY `idx_backup_filename` (`filename`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='数据备份记录';

-- -------------------------------------------------- fa_wechat_account
CREATE TABLE IF NOT EXISTS `fa_wechat_account` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) DEFAULT '' COMMENT '账号名称',
  `type` varchar(20) DEFAULT 'official' COMMENT 'official=公众号 mini=小程序',
  `account_type` varchar(20) DEFAULT 'service' COMMENT 'subscribe=订阅号 service=服务号 mini=小程序',
  `verify_type` varchar(20) DEFAULT 'personal' COMMENT 'personal=个人 enterprise=企业 government=政府 media=媒体 organization=组织 other=其他',
  `appid` varchar(64) DEFAULT '' COMMENT 'AppID',
  `appsecret` varchar(255) DEFAULT '' COMMENT 'AppSecret（AES 加密存储）',
  `token` varchar(64) DEFAULT '' COMMENT '服务器配置 Token',
  `aes_key` varchar(64) DEFAULT '' COMMENT '消息加解密 EncodingAESKey（43位）',
  `original_id` varchar(64) DEFAULT '' COMMENT '原始ID gh_xxx',
  `qrcode` varchar(255) DEFAULT '' COMMENT '账号二维码图片',
  `remark` varchar(255) DEFAULT '' COMMENT '备注',
  `status` tinyint(1) DEFAULT '1' COMMENT '1=启用 0=停用',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_wechat_account_appid` (`appid`),
  KEY `idx_wechat_account_type` (`type`),
  KEY `idx_wechat_account_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='公众号/小程序账号表';

-- -------------------------------------------------- fa_wechat_fans
CREATE TABLE IF NOT EXISTS `fa_wechat_fans` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int(11) unsigned DEFAULT '0' COMMENT '所属账号ID',
  `openid` varchar(64) DEFAULT '' COMMENT 'OpenID',
  `unionid` varchar(64) DEFAULT '' COMMENT 'UnionID',
  `user_id` int(11) unsigned DEFAULT '0' COMMENT '绑定的客户端用户ID',
  `nickname` varchar(100) DEFAULT '' COMMENT '昵称',
  `avatar` varchar(255) DEFAULT '' COMMENT '头像',
  `gender` tinyint(1) DEFAULT '0' COMMENT '性别 0未知 1男 2女',
  `country` varchar(50) DEFAULT '' COMMENT '国家',
  `province` varchar(50) DEFAULT '' COMMENT '省份',
  `city` varchar(50) DEFAULT '' COMMENT '城市',
  `subscribe` tinyint(1) DEFAULT '1' COMMENT '关注状态 1=已关注 0=未关注',
  `subscribe_time` int(11) unsigned DEFAULT '0' COMMENT '关注时间',
  `tags` varchar(500) DEFAULT '' COMMENT '标签ID列表（逗号分隔）',
  `remark` varchar(255) DEFAULT '' COMMENT '备注',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_wechat_fans_account_openid` (`account_id`,`openid`),
  KEY `idx_wechat_fans_unionid` (`unionid`),
  KEY `idx_wechat_fans_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='微信粉丝表';

-- -------------------------------------------------- fa_user
CREATE TABLE IF NOT EXISTS `fa_user` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(50) DEFAULT '' COMMENT '用户名',
  `password` varchar(255) DEFAULT '' COMMENT '密码（bcrypt）',
  `nickname` varchar(50) DEFAULT '' COMMENT '昵称',
  `avatar` varchar(255) DEFAULT '' COMMENT '头像',
  `mobile` varchar(20) DEFAULT '' COMMENT '手机号',
  `email` varchar(100) DEFAULT '' COMMENT '邮箱',
  `gender` tinyint(1) DEFAULT '0' COMMENT '性别 0未知 1男 2女',
  `status` tinyint(1) DEFAULT '1' COMMENT '1=启用 0=禁用',
  `last_login_time` int(11) unsigned DEFAULT '0' COMMENT '最后登录时间',
  `last_login_ip` varchar(64) DEFAULT '' COMMENT '最后登录IP',
  `register_ip` varchar(64) DEFAULT '' COMMENT '注册IP',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_username` (`username`),
  KEY `idx_user_mobile` (`mobile`),
  KEY `idx_user_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='客户端用户表';

-- -------------------------------------------------- fa_user_social
CREATE TABLE IF NOT EXISTS `fa_user_social` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) unsigned DEFAULT '0' COMMENT '客户端用户ID',
  `account_id` int(11) unsigned DEFAULT '0' COMMENT '微信账号ID',
  `platform` varchar(20) DEFAULT 'mp' COMMENT 'mp=公众号 mini=小程序',
  `openid` varchar(64) DEFAULT '' COMMENT 'OpenID',
  `unionid` varchar(64) DEFAULT '' COMMENT 'UnionID',
  `nickname` varchar(100) DEFAULT '' COMMENT '昵称快照',
  `avatar` varchar(255) DEFAULT '' COMMENT '头像快照',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_social_account_openid` (`account_id`,`openid`),
  KEY `idx_user_social_user_id` (`user_id`),
  KEY `idx_user_social_unionid` (`unionid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='客户端用户第三方绑定表';

-- -------------------------------------------------- fa_user_token
CREATE TABLE IF NOT EXISTS `fa_user_token` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(11) unsigned DEFAULT '0' COMMENT '客户端用户ID',
  `token` varchar(128) DEFAULT '' COMMENT '访问令牌',
  `refresh_token` varchar(128) DEFAULT '' COMMENT '刷新令牌',
  `platform` varchar(20) DEFAULT 'h5' COMMENT '登录端 h5/mp/mini/app/pc',
  `expire_time` int(11) unsigned DEFAULT '0' COMMENT '令牌过期时间',
  `refresh_expire_time` int(11) unsigned DEFAULT '0' COMMENT '刷新令牌过期时间',
  `status` tinyint(1) DEFAULT '1' COMMENT '1=有效 0=已失效',
  `ip` varchar(64) DEFAULT '' COMMENT '签发IP',
  `create_time` int(11) unsigned DEFAULT NULL COMMENT '创建时间',
  `update_time` int(11) unsigned DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_token_token` (`token`),
  KEY `idx_user_token_refresh` (`refresh_token`),
  KEY `idx_user_token_user_platform` (`user_id`,`platform`),
  KEY `idx_user_token_expire_time` (`expire_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='客户端用户令牌表';


SET FOREIGN_KEY_CHECKS = 1;
