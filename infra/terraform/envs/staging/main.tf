locals {
  name = "platform-staging"
}

module "security" {
  source = "../../modules/security"
  name   = local.name
}

module "network" {
  source                = "../../modules/network"
  name                  = local.name
  cidr                  = "10.20.0.0/16"
  single_nat_gateway    = true
  flow_logs_kms_key_arn = module.security.infra_kms_key_arn
}

# Shared by all application tasks; referenced by the database, cache and load balancer rules.
resource "aws_security_group" "tasks" {
  name        = "${local.name}-tasks"
  description = "ECS application tasks"
  vpc_id      = module.network.vpc_id
}

# Outbound: database, cache, AWS APIs and third-party providers (payments, email, video) via NAT.
resource "aws_vpc_security_group_egress_rule" "tasks_all" {
  security_group_id = aws_security_group.tasks.id
  cidr_ipv4         = "0.0.0.0/0"
  ip_protocol       = "-1"
}

module "data" {
  source                 = "../../modules/data"
  name                   = local.name
  vpc_id                 = module.network.vpc_id
  isolated_subnet_ids    = module.network.isolated_subnet_ids
  kms_key_arn            = module.security.infra_kms_key_arn
  app_security_group_ids = [aws_security_group.tasks.id]

  # Staging sizing. Production: multi_az = true, cache_replicas >= 1, larger classes.
  db_instance_class = "db.t4g.small"
  multi_az          = false
  cache_node_type   = "cache.t4g.micro"
  cache_replicas    = 0
}

module "storage" {
  source      = "../../modules/storage"
  bucket_name = var.uploads_bucket_name
  kms_key_arn = module.security.infra_kms_key_arn
}

module "app" {
  source          = "../../modules/app"
  name            = local.name
  app_env         = "staging"
  domain_name     = var.domain_name
  certificate_arn = var.certificate_arn
  image_tag       = var.image_tag

  vpc_id                 = module.network.vpc_id
  public_subnet_ids      = module.network.public_subnet_ids
  private_subnet_ids     = module.network.private_subnet_ids
  task_security_group_id = aws_security_group.tasks.id

  infra_kms_key_arn       = module.security.infra_kms_key_arn
  data_class_kms_key_arns = module.security.data_class_kms_key_arns
  field_key_secret_arns   = module.security.field_key_secret_arns
  app_key_secret_arn      = module.security.app_key_secret_arn

  db_endpoint           = module.data.db_endpoint
  db_port               = module.data.db_port
  db_name               = module.data.db_name
  db_secret_arn         = module.data.db_master_secret_arn
  cache_endpoint        = module.data.cache_endpoint
  cache_auth_secret_arn = module.data.cache_auth_secret_arn

  uploads_bucket_name = module.storage.bucket_name
  uploads_bucket_arn  = module.storage.bucket_arn

  alarm_topic_arns = var.alarm_topic_arns
}
