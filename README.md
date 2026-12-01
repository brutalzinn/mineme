# mineme 

preview [mineme](https://mineme.robertinho.net/dashboard)

### Why this exists?

Every december i allocate a server at brazil to play minecraft with my friends. The most incovenient is sync all game files and mods between all players

mineme solves this with web painel to manage modpacks and custom minecraft mods for forge and fabric compatible with 1.12.2 to latest minecraft recent

The most cool feature: mineme doesnt depends of minecraft launcher. Just install forge or fabric and download the mineme mod for that version.

Take look releases page and you found the assets to download

simple but works.

### Setup (local) 

just use docker 
docker compose up -d and everything you need to test is ready.

### Setup (VPS)

I recommend usage apache or nginx to avoid multiple docker running at you vps. use vhost to redirect to correctly urls.

You dont need a powerful vps machine to run this project. if you have 2gb of ram and just 2 virtual cpus you can run it

# Advisory

This project uses sqlite to store data for now. Because is at testing phase.
