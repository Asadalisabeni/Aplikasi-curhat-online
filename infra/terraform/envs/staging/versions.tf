terraform {
  required_version = ">= 1.10"

  required_providers {
    aws    = { source = "hashicorp/aws", version = "~> 6.62" }
    random = { source = "hashicorp/random", version = "~> 3.7" }
  }

  # Values come from backend.hcl (not committed):  terraform init -backend-config=backend.hcl
  backend "s3" {
    key          = "staging/terraform.tfstate"
    region       = "ap-southeast-3"
    encrypt      = true
    use_lockfile = true
  }
}

provider "aws" {
  region = "ap-southeast-3"

  # Guard against applying staging into the wrong account.
  allowed_account_ids = [var.aws_account_id]

  default_tags {
    tags = {
      project     = "platform"
      environment = "staging"
      managed_by  = "terraform"
    }
  }
}
