package com.mineme.sync.core;

import org.slf4j.Logger;

import java.io.IOException;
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
            ProcessHandle.Info info = ProcessHandle.current().info();
            Optional<String> command = info.command();
            Optional<String[]> arguments = info.arguments();

            if (command.isEmpty() || arguments.isEmpty()) {
                logger.error("[MineMe] Cannot restart automatically: process command/arguments " +
                        "are not available on this platform. Command present={}, arguments present={}",
                        command.isPresent(), arguments.isPresent());
                return false;
            }

            List<String> fullCommand = new java.util.ArrayList<>();
            fullCommand.add(command.get());
            fullCommand.addAll(List.of(arguments.get()));

            logger.info("[MineMe] Relaunching with {} argument(s)...", arguments.get().length);

            ProcessBuilder builder = new ProcessBuilder(fullCommand);
            builder.inheritIO();
            builder.start();

            return true;
        } catch (IOException | UnsupportedOperationException | SecurityException e) {
            logger.error("[MineMe] Failed to relaunch Minecraft automatically: {}", e.toString());
            return false;
        }
    }
}
