# Copy to deploy/deploy.config.sh and fill in. deploy.config.sh is gitignored (it holds your login details).
SSH_USER="cpanelusername"         # cPanel username
SSH_HOST="medalbumin.com"         # or the server hostname from the hosting welcome email
SSH_PORT="22"                     # yegara usually 22; some hosts use 2222
SSH_KEY="$HOME/.ssh/id_ed25519"   # private key whose public half is authorised in cPanel → SSH Access

# Where things live on the server (match deploy/DEPLOY.md).
REMOTE_REPO="app"                 # git checkout → ~/app (backend in ~/app/backend)
REMOTE_WEB="public_html"          # web root of medalbumin.com
BRANCH="main"
