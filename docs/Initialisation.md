
Use the console command from Phase 0. Run it from the Taskora folder with -it, so you can type the password at a hidden prompt:

docker compose exec -it -u www-data app php artisan taskora:create-platform-admin

It asks for:
1. Email address. This is what you sign in with.
2. Full name.
3. Password, at least 12 characters, typed twice. It isn't shown as you type and doesn't end up in your shell history.

You can also pass the name and email up front, and it will then only ask for the password:

docker compose exec -it -u www-data app php artisan taskora:create-platform-admin --name="Charl" --email="you@yourdomain.com"

Then sign in at http://localhost:8083. You'll see Platform → Clients in the sidebar, where you create clients and invite their administrators.

Good to know:
- This is the only way to create one. No page or form can make someone a platform admin.
- Existing accounts get promoted. If the email already has an account, the command makes it a platform admin and leaves its password unchanged, so it  won't ask for one.                                                      The dev seeder already made one. admin@example.com / password is a platform admin, but it's for development only. Use your own account for anything real.
