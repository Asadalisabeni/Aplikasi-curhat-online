output "alb_dns_name" {
  description = "Point domain_name here (CNAME/alias)."
  value       = module.app.alb_dns_name
}

output "ecr_repository_urls" { value = module.app.ecr_repository_urls }
output "ecs_cluster" { value = module.app.cluster_name }
output "migrate_task_definition" { value = module.app.migrate_task_definition }
output "private_subnet_ids" { value = module.network.private_subnet_ids }
output "task_security_group_id" { value = aws_security_group.tasks.id }
output "field_key_secret_arns" { value = module.security.field_key_secret_arns }
output "app_key_secret_arn" { value = module.security.app_key_secret_arn }
