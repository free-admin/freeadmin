/*
 | 作者：赵建闯    邮箱：ansuxinkf@163.com
 */
-- =======================================================================
-- FreeAdmin 数据表清理脚本（自动生成）
-- 作用：删除 FreeAdmin 自身的 32 张表，得到干净的库，随后可导入 freeadmin.sql 或走安装向导重装。
-- 警告：DROP 不可撤销，执行前请先备份。本脚本只会删除下列明确列出的表，不会触及库中的其他业务表。
-- 默认表前缀：fa_（换前缀请同步替换本文件中的表名）
-- =======================================================================

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `fa_user_token`;
DROP TABLE IF EXISTS `fa_user_social`;
DROP TABLE IF EXISTS `fa_user`;
DROP TABLE IF EXISTS `fa_wechat_fans`;
DROP TABLE IF EXISTS `fa_wechat_account`;
DROP TABLE IF EXISTS `fa_backup`;
DROP TABLE IF EXISTS `fa_sensitive_word`;
DROP TABLE IF EXISTS `fa_crontab_log`;
DROP TABLE IF EXISTS `fa_crontab`;
DROP TABLE IF EXISTS `fa_mail_log`;
DROP TABLE IF EXISTS `fa_sms_log`;
DROP TABLE IF EXISTS `fa_message`;
DROP TABLE IF EXISTS `fa_region`;
DROP TABLE IF EXISTS `fa_dept`;
DROP TABLE IF EXISTS `fa_api_log`;
DROP TABLE IF EXISTS `fa_api_token`;
DROP TABLE IF EXISTS `fa_upload`;
DROP TABLE IF EXISTS `fa_trash`;
DROP TABLE IF EXISTS `fa_login_log`;
DROP TABLE IF EXISTS `fa_log`;
DROP TABLE IF EXISTS `fa_dict_item`;
DROP TABLE IF EXISTS `fa_dict_type`;
DROP TABLE IF EXISTS `fa_config`;
DROP TABLE IF EXISTS `fa_config_group`;
DROP TABLE IF EXISTS `fa_admin_pref`;
DROP TABLE IF EXISTS `fa_menu`;
DROP TABLE IF EXISTS `fa_role_node`;
DROP TABLE IF EXISTS `fa_auth_node`;
DROP TABLE IF EXISTS `fa_admin_role`;
DROP TABLE IF EXISTS `fa_role`;
DROP TABLE IF EXISTS `fa_admin`;
DROP TABLE IF EXISTS `fa_migrations`;

SET FOREIGN_KEY_CHECKS = 1;
