# KMS keys and secret containers.
#
# Secret VALUES are never written by Terraform (they would land in state). Terraform creates empty
# secrets; operators fill them once with `aws secretsmanager put-secret-value` (see infra/terraform/README.md).

terraform {
  required_providers {
    aws = { source = "hashicorp/aws", version = "~> 6.62" }
  }
}

variable "name" { type = string }

variable "data_classes" {
  description = "Field-encryption data classes; must match backend/config/crypto.php."
  type        = list(string)
  default     = ["personal", "clinical", "messages", "identity_docs", "finance"]
}

variable "deletion_window_days" {
  type    = number
  default = 30
}

data "aws_caller_identity" "current" {}
data "aws_region" "current" {}

# Infrastructure key: RDS, ElastiCache, S3, ECR, CloudWatch Logs, generic secrets.
data "aws_iam_policy_document" "infra_key" {
  statement {
    sid       = "AccountAdmin"
    actions   = ["kms:*"]
    resources = ["*"]
    principals {
      type        = "AWS"
      identifiers = ["arn:aws:iam::${data.aws_caller_identity.current.account_id}:root"]
    }
  }

  statement {
    sid       = "CloudWatchLogs"
    actions   = ["kms:Encrypt*", "kms:Decrypt*", "kms:ReEncrypt*", "kms:GenerateDataKey*", "kms:Describe*"]
    resources = ["*"]
    principals {
      type        = "Service"
      identifiers = ["logs.${data.aws_region.current.region}.amazonaws.com"]
    }
    condition {
      test     = "ArnLike"
      variable = "kms:EncryptionContext:aws:logs:arn"
      values   = ["arn:aws:logs:${data.aws_region.current.region}:${data.aws_caller_identity.current.account_id}:*"]
    }
  }
}

resource "aws_kms_key" "infra" {
  description             = "${var.name} infrastructure encryption"
  enable_key_rotation     = true
  deletion_window_in_days = var.deletion_window_days
  policy                  = data.aws_iam_policy_document.infra_key.json
}

resource "aws_kms_alias" "infra" {
  name          = "alias/${var.name}-infra"
  target_key_id = aws_kms_key.infra.key_id
}

# One key per data class: limits blast radius and allows crypto-shredding a single class.
resource "aws_kms_key" "data_class" {
  for_each                = toset(var.data_classes)
  description             = "${var.name} field encryption: ${each.key}"
  enable_key_rotation     = true
  deletion_window_in_days = var.deletion_window_days
}

resource "aws_kms_alias" "data_class" {
  for_each      = aws_kms_key.data_class
  name          = "alias/${var.name}-data-${replace(each.key, "_", "-")}"
  target_key_id = each.value.key_id
}

# Field-encryption key rings (value format: "<keyId>:<base64 key>[,...]", from `php artisan crypto:generate-key`).
# Each secret is wrapped by its own data-class KMS key.
resource "aws_secretsmanager_secret" "field_keys" {
  for_each                = toset(var.data_classes)
  name                    = "${var.name}/field-keys/${each.key}"
  description             = "FIELD_KEYS_${upper(each.key)} for the backend"
  kms_key_id              = aws_kms_key.data_class[each.key].arn
  recovery_window_in_days = 30
}

resource "aws_secretsmanager_secret" "app_key" {
  name                    = "${var.name}/app-key"
  description             = "Laravel APP_KEY (base64:...)"
  kms_key_id              = aws_kms_key.infra.arn
  recovery_window_in_days = 30
}

output "infra_kms_key_arn" { value = aws_kms_key.infra.arn }

output "data_class_kms_key_arns" {
  value = { for k, v in aws_kms_key.data_class : k => v.arn }
}

output "field_key_secret_arns" {
  value = { for k, v in aws_secretsmanager_secret.field_keys : k => v.arn }
}

output "app_key_secret_arn" { value = aws_secretsmanager_secret.app_key.arn }
