variable "aws_account_id" {
  description = "The staging AWS account (provider refuses any other)."
  type        = string
}

variable "domain_name" {
  description = "Public API/admin host for staging, e.g. api.staging.example.id."
  type        = string
}

variable "certificate_arn" {
  description = "ACM certificate in ap-southeast-3 covering domain_name."
  type        = string
}

variable "uploads_bucket_name" {
  description = "Globally unique bucket name for uploads."
  type        = string
}

variable "image_tag" {
  description = "Git SHA of the images to deploy; set by the deploy pipeline."
  type        = string
}

variable "alarm_topic_arns" {
  type    = list(string)
  default = []
}
