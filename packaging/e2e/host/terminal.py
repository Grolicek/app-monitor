import os
import pty
import select
import sys
import time

answers = sys.argv[1].split(',')
command = sys.argv[2:]
child, terminal = pty.fork()

if child == 0:
    os.execvp(command[0], command)

seen = b''
ends = time.time() + 300

while time.time() < ends:
    ready, _, _ = select.select([terminal], [], [], 1.0)

    if ready:
        try:
            part = os.read(terminal, 65536)
        except OSError:
            break

        if not part:
            break

        os.write(1, part)
        seen += part
    elif answers and seen.rstrip(b' ').endswith((b']', b'\x1b[0m', b':')):
        os.write(terminal, answers.pop(0).encode() + b'\n')
        seen = b''

sys.exit(os.waitstatus_to_exitcode(os.waitpid(child, 0)[1]))
