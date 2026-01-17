#!/bin/bash

# Quick start script for Talk Proposals PHP Monolith

set -e

echo "🚀 Starting Talk Proposals PHP Monolith..."

# Check if .env exists
if [ ! -f .env ]; then
    echo "⚠️  .env file not found. Creating from template..."
    cat > .env << 'EOF'
APP_NAME="Talk Proposals"
APP_ENV=local
APP_DEBUG=true
APP_KEY=

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=talk_proposals
DB_USERNAME=root
DB_PASSWORD=

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_COOKIE=talk-proposals-session
SESSION_PATH=/
SESSION_DOMAIN=
SESSION_SECURE_COOKIE=
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

CACHE_DRIVER=file
QUEUE_CONNECTION=database

PUSHER_APP_ID=
PUSHER_APP_KEY=
PUSHER_APP_SECRET=
PUSHER_APP_CLUSTER=mt1

MAIL_MAILER=smtp
MAIL_HOST=smtp.mailtrap.io
MAIL_PORT=2525
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@talkproposals.local
MAIL_FROM_NAME="Talk Proposals"
EOF
    echo "✅ .env file created. Please edit it with your database credentials."
    echo ""
    read -p "Press Enter to continue after editing .env (or Ctrl+C to exit)..."
fi

# Check if vendor exists
if [ ! -d vendor ]; then
    echo "📦 Installing Composer dependencies..."
    composer install
fi

# Create storage directories
echo "📁 Creating storage directories..."
mkdir -p storage/app/proposals
mkdir -p storage/framework/cache
mkdir -p storage/logs
chmod -R 775 storage 2>/dev/null || true

# Check if migrations have run (check for users table)
if ! php -r "require 'vendor/autoload.php'; \$db = new \App\Bootstrap\App(); \$db->getDatabase()->query('SHOW TABLES LIKE \"users\"')->fetch();" 2>/dev/null; then
    echo "🗄️  Running database migrations..."
    php database/migrate.php
    
    echo "🌱 Seeding admin user..."
    php database/seed.php
    echo ""
    echo "✅ Admin user created:"
    echo "   Email: admin@talkproposals.local"
    echo "   Password: admin123"
    echo ""
fi

# Start PHP server
echo "🌐 Starting PHP development server on http://localhost:8000"
echo ""
echo "To stop the server, press Ctrl+C"
echo ""

php -S localhost:8000 -t public
