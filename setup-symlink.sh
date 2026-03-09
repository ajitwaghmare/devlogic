#!/bin/bash
# Script to replace htdocs copy with a symlink to the workspace
# This ensures all edits in the workspace are immediately live

echo "=== Replacing htdocs copy with symlink ==="

# Backup current htdocs copy (just in case)
if [ -d "/opt/lampp/htdocs/php-lead-management" ] && [ ! -L "/opt/lampp/htdocs/php-lead-management" ]; then
    echo "Backing up current htdocs copy..."
    sudo mv /opt/lampp/htdocs/php-lead-management /opt/lampp/htdocs/php-lead-management.bak
    echo "Backup saved to /opt/lampp/htdocs/php-lead-management.bak"
fi

# Create symlink
echo "Creating symlink..."
sudo ln -sf /home/harish/Ajit/php-lead-management /opt/lampp/htdocs/php-lead-management

# Verify
if [ -L "/opt/lampp/htdocs/php-lead-management" ]; then
    echo "SUCCESS: Symlink created!"
    echo "  /opt/lampp/htdocs/php-lead-management -> /home/harish/Ajit/php-lead-management"
    echo ""
    echo "All changes in your workspace will now be live immediately."
else
    echo "ERROR: Failed to create symlink"
    # Restore backup
    if [ -d "/opt/lampp/htdocs/php-lead-management.bak" ]; then
        sudo mv /opt/lampp/htdocs/php-lead-management.bak /opt/lampp/htdocs/php-lead-management
        echo "Restored backup."
    fi
fi
