#!/bin/bash
# Initialize seed data for testing journal
# This script copies seed files to the private/public directories if they don't exist

SEED_DIR="/seed-data"
PRIVATE_DIR="/var/www/files"

# Check if journals directory exists in seed data
if [ -d "$SEED_DIR/journals" ]; then
    # Check if journals directory is empty or doesn't exist in private
    if [ ! -d "$PRIVATE_DIR/journals" ] || [ -z "$(ls -A $PRIVATE_DIR/journals 2>/dev/null)" ]; then
        echo "[Init] Copying seed journal files..."
        mkdir -p "$PRIVATE_DIR"
        cp -r "$SEED_DIR/journals" "$PRIVATE_DIR/"
        chown -R www-data:www-data "$PRIVATE_DIR/journals"
        echo "[Init] Seed files copied successfully"
    else
        echo "[Init] Journal files already exist, skipping seed data copy"
    fi
fi
