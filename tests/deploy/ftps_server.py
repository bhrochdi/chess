"""Serveur FTPS minimal pour tests/deploy/deploy.sh : un dossier, un compte, un journal des commandes.

    python3 ftps_server.py <dossier> <certificat.pem> <journal> <fichier-port>

Une commande dont le chemin contient le texte du fichier <journal>.refus est refusée (552 pour un envoi, 550 pour un
renommage). Seulement ce que curl demande : ce n'est pas un serveur à exposer.
"""
import contextlib
import os
import socket
import ssl
import sys
import threading

root, cert, journal, port_file = sys.argv[1:5]
context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
context.load_cert_chain(cert)
lock = threading.Lock()


def note(line):
    with lock, open(journal, "a", encoding="utf-8", newline="\n") as log:
        log.write(line + "\n")


def refused(path):
    try:
        with open(journal + ".refus", encoding="utf-8") as rule:
            return rule.read().strip() in path
    except FileNotFoundError:
        return False


def serve(sock):
    cwd, renamed, passive = "/", None, None
    stream = sock.makefile("rb")

    def say(text):
        sock.sendall((text + "\r\n").encode())

    def real(path):
        """Chemin annoncé par le client → chemin FTP absolu et fichier du disque, sans sortir du dossier servi."""
        full = os.path.normpath(os.path.join(cwd, path)).replace("\\", "/")
        return full, os.path.join(root, full.lstrip("/"))

    def data():
        conn, _ = passive.accept()
        return context.wrap_socket(conn, server_side=True)

    say("220 essai")
    while line := stream.readline():
        command, _, arg = line.decode().rstrip("\r\n").partition(" ")
        command = command.upper()
        if command == "AUTH":
            say("234 TLS")
            sock = context.wrap_socket(sock, server_side=True)
            stream = sock.makefile("rb")
        elif command == "USER":
            say("331 mot de passe")
        elif command == "PASS":
            say("230 bienvenue")
        elif command in ("PBSZ", "PROT", "TYPE", "NOOP"):
            say("200 ok")
        elif command == "PWD":
            say('257 "%s"' % cwd)
        elif command == "CWD":
            full, disk = real(arg)
            if os.path.isdir(disk):
                cwd = full
                say("250 ok")
            else:
                say("550 dossier absent")
        elif command == "MKD":
            full, disk = real(arg)
            os.makedirs(disk, exist_ok=True)
            say('257 "%s"' % full)
        elif command == "EPSV":
            passive = socket.create_server(("127.0.0.1", 0))
            say("229 ok (|||%d|)" % passive.getsockname()[1])
        elif command == "STOR":
            full, disk = real(arg)
            if refused(full):
                note("REFUS STOR " + full)
                say("552 refusé")
                continue
            note("STOR " + full)
            say("150 envoi")
            with data() as conn, open(disk, "wb") as out:
                while block := conn.recv(65536):
                    out.write(block)
            say("226 reçu")
        elif command == "RETR":
            full, disk = real(arg)
            if not os.path.isfile(disk):
                say("550 fichier absent")
                continue
            say("150 lecture")
            with data() as conn, open(disk, "rb") as source:
                conn.sendall(source.read())
                with contextlib.suppress(OSError):
                    conn.unwrap()  # fin annoncée : sans elle, curl croit le fichier tronqué
            say("226 lu")
        elif command == "RNFR":
            renamed = real(arg)
            say("350 suite" if os.path.isfile(renamed[1]) else "550 fichier absent")
        elif command == "RNTO":
            full, disk = real(arg)
            if refused(full):
                note("REFUS RNTO " + full)
                say("550 refusé")
                continue
            os.replace(renamed[1], disk)
            note("RNTO " + full)
            say("250 renommé")
        elif command == "QUIT":
            say("221 au revoir")
            break
        else:
            say("502 inconnu")


def guarded(sock):
    try:
        serve(sock)
    except OSError as error:  # client parti sans prévenir
        print("connexion close :", error, file=sys.stderr)
    finally:
        sock.close()


listener = socket.create_server(("127.0.0.1", 0))
with open(port_file + ".tmp", "w", encoding="ascii") as out:
    out.write(str(listener.getsockname()[1]))
os.replace(port_file + ".tmp", port_file)
while True:
    client, _ = listener.accept()
    threading.Thread(target=guarded, args=(client,), daemon=True).start()
