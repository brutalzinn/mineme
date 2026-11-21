package com.mineme.sync.core;

import org.slf4j.Logger;

import java.io.IOException;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;
import java.util.Optional;

/**
 * Relaunches the current JVM process using the exact command/arguments it was
 * originally started with (as reported by {@link ProcessHandle}), then exits
 * the current process.
 *
 * This deliberately does NOT try to reconstruct the launch line from
 * FML/Forge internals - {@code ProcessHandle} is the reliable OS-level source
 * and captures whatever TLauncher (or any other launcher) actually passed on
 * the command line, access token included.
 */
public final class RestartManager {

    private RestartManager() {
    }

    /**
     * Attempts to spawn a replacement process identical to the current one and
     * then terminate the current process.
     *
     * @return true if a replacement process was successfully spawned (the
     *         caller should expect the JVM to exit shortly after this returns);
     *         false if restart isn't possible on this system, in which case
     *         nothing was spawned and the current process keeps running.
     */
    public static boolean restart(Logger logger) {
        try {
            String[] commandLine = currentCommandLine();
            if (commandLine == null) {
                logger.error("[MineMe] Cannot restart automatically: process command/arguments "
                        + "are not available on this platform or Java version.");
                return false;
            }

            List<String> fullCommand = new ArrayList<>(Arrays.asList(commandLine));
            logger.info("[MineMe] Relaunching with {} argument(s)...", commandLine.length - 1);

            ProcessBuilder builder = new ProcessBuilder(fullCommand);
            builder.inheritIO();
            builder.start();

            return true;
        } catch (IOException | UnsupportedOperationException | SecurityException e) {
            logger.error("[MineMe] Failed to relaunch Minecraft automatically: {}", e.toString());
            return false;
        }
    }

    /**
     * Reads the current process's command and arguments through {@code ProcessHandle}
     * via reflection, so this class still loads on Java 8 (MC 1.12.2-1.16.5), where it
     * returns null and callers fall back to "restart manually".
     */
    @SuppressWarnings("unchecked")
    static String[] currentCommandLine() {
        try {
            Class<?> handleClass = Class.forName("java.lang.ProcessHandle");
            Object current = handleClass.getMethod("current").invoke(null);
            Object info = handleClass.getMethod("info").invoke(current);
            Class<?> infoClass = Class.forName("java.lang.ProcessHandle$Info");
            Optional<String> command = (Optional<String>) infoClass.getMethod("command").invoke(info);
            Optional<String[]> arguments = (Optional<String[]>) infoClass.getMethod("arguments").invoke(info);
            if (!command.isPresent() || !arguments.isPresent()) {
                return null;
            }
            String[] args = arguments.get();
            String[] full = new String[args.length + 1];
            full[0] = command.get();
            System.arraycopy(args, 0, full, 1, args.length);
            return full;
        } catch (ReflectiveOperationException | RuntimeException e) {
            return null;
        }
    }
}
