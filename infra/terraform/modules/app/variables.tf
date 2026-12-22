variable "name" { type = string }
variable "app_env" { type = string }
variable "domain_name" { type = string }

variable "certificate_arn" {
  description = "ACM certificate (same region) for domain_name."
  type        = string
}

variable "image_tag" {
  description = "Immutable image tag (git SHA) deployed to every service."
  type        = string
}

variable "vpc_id" { type = string }
variable "public_subnet_ids" { type = list(string) }
variable "private_subnet_ids" { type = list(string) }
variable "task_security_group_id" { type = string }

variable "infra_kms_key_arn" { type = string }
variable "data_class_kms_key_arns" { type = map(string) }
variable "field_key_secret_arns" { type = map(string) }
variable "app_key_secret_arn" { type = string }

variable "db_endpoint" { type = string }
variable "db_port" { type = number }
variable "db_name" { type = string }
variable "db_secret_arn" { type = string }
variable "cache_endpoint" { type = string }
variable "cache_auth_secret_arn" { type = string }

variable "uploads_bucket_name" { type = string }
variable "uploads_bucket_arn" { type = string }

variable "extra_environment" {
  description = "Additional non-secret environment variables."
  type        = map(string)
  default     = {}
}

variable "web_cpu" {
  type    = number
  default = 512
}

variable "web_memory" {
  type    = number
  default = 1024
}

variable "web_desired_count" {
  type    = number
  default = 1
}

variable "worker_cpu" {
  type    = number
  default = 256
}

variable "worker_memory" {
  type    = number
  default = 512
}

variable "worker_desired_count" {
  type    = number
  default = 1
}

variable "log_retention_days" {
  type    = number
  default = 90
}

variable "deletion_protection" {
  type    = bool
  default = true
}

variable "alarm_topic_arns" {
  type    = list(string)
  default = []
}
