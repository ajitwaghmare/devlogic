#!/bin/bash
# Script to stop conflicting MySQL processes and start XAMPP with MySQL

echo "=== Stopping any existing MySQL/MariaDB processes ==="

# Stop system MySQL/MariaDB service if running
sudo systemctl stop mysql 2>/dev/null && echo "Stopped mysql service" || echo "mysql service not active"
sudo systemctl stop mariadb 2>/dev/null && echo "Stopped mariadb service" || echo "mariadb service not active"
sudo systemctl stop mysqld 2>/dev/null && echo "Stopped mysqld service" || echo "mysqld service not active"

# Disable system MySQL from starting on boot
sudo systemctl disable mysql 2>/dev/null && echo "Disabled mysql on boot" || true
sudo systemctl disable mariadb 2>/dev/null && echo "Disabled mariadb on boot" || true
sudo systemctl disable mysqld 2>/dev/null && echo "Disabled mysqld on boot" || true

# Kill any remaining MySQL/MariaDB processes
if pgrep -x "mysqld" > /dev/null || pgrep -x "mariadbd" > /dev/null; then
    echo "Killing remaining MySQL/MariaDB processes..."
    sudo killall mysqld 2>/dev/null
    sudo killall mariadbd 2>/dev/null
    sudo killall mysqld_safe 2>/dev/null
    sleep 2

    # Force kill if still running
    if pgrep -x "mysqld" > /dev/null || pgrep -x "mariadbd" > /dev/null; then
        echo "Force killing MySQL/MariaDB processes..."
        sudo killall -9 mysqld 2>/dev/null
        sudo killall -9 mariadbd 2>/dev/null
        sudo killall -9 mysqld_safe 2>/dev/null
        sleep 1
    fi
fi

# Verify no MySQL processes remain
if pgrep -x "mysqld" > /dev/null || pgrep -x "mariadbd" > /dev/null; then
    echo "WARNING: Some MySQL processes are still running:"
    ps aux | grep -E "mysql|mariadb" | grep -v grep
else
    echo "All MySQL/MariaDB processes stopped."
fi

echo ""
echo "=== Starting XAMPP ==="
sudo /opt/lampp/lampp start

echo ""
echo "=== XAMPP Status ==="
sudo /opt/lampp/lampp status
