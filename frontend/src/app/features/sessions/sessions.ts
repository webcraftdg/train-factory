
import { Component, inject, OnInit, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import {
  SessionsService
} from '../../core/api/sessions';

import {Session} from '../sessions/models/session'
import { Permissions, Role } from '../../core/auth/permissions';
import { Capacitor } from '@capacitor/core';
import { Filesystem, Directory } from '@capacitor/filesystem';
import { Share } from '@capacitor/share';

@Component({
  selector: 'app-sessions',
  standalone: true,
  imports: [RouterLink],
  templateUrl: './sessions.html',
  styleUrl: './sessions.css'
})
export class Sessions implements OnInit {
  private readonly sessionsService = inject(SessionsService);

  readonly sessions = signal<Session[]>([]);
  readonly loading = signal(true);
  readonly deletingId = signal<number | null>(null);
  readonly downloadingId = signal<number | null>(null);
  readonly duplicatingId = signal<number | null>(null);
  readonly error = signal<string | null>(null);
  readonly permissions = inject(Permissions);
  ngOnInit(): void {
    console.log(this.permissions.hasRole(Role.CREATOR), this.permissions.hasRole(Role.COACH));
    this.loadSessions();
  }

  loadSessions(): void {
    this.loading.set(true);
    this.error.set(null);

    this.sessionsService.getAll().subscribe({
      next: data => {
        this.sessions.set(data);
        this.loading.set(false);
      },
      error: () => {
        this.error.set('Impossible de charger les séances.');
        this.loading.set(false);
      }
    });
  }

  deleteSession(session: Session): void {
    if (!confirm(`Supprimer la séance « ${session.name} » ?`)) {
      return;
    }
    if (session.id) {
      this.deletingId.set(session.id);
      this.error.set(null);

      this.sessionsService.delete(session.id).subscribe({
        next: () => {
          this.sessions.update(items =>
            items.filter(item => item.id !== session.id)
          );
          this.deletingId.set(null);
        },
        error: () => {
          this.error.set('Impossible de supprimer cette séance.');
          this.deletingId.set(null);
        }
      });
    }
  }

  private blobToBase64(blob: Blob): Promise<string> {
    return new Promise((resolve, reject) => {
          const reader = new FileReader();

          reader.onload = () => {
              const result = reader.result as string;
              resolve(result.split(',')[1]);
          };

          reader.onerror = () => reject(reader.error);

          reader.readAsDataURL(blob);
      });
  }

  private async downloadNative(
        blob: Blob,
        filename: string
    ): Promise<void> {

        const base64 = await this.blobToBase64(blob);

        const file = await Filesystem.writeFile({
            path: filename,
            data: base64,
            directory: Directory.Cache
        });

        try {
            await Share.share({
                title: 'Exporter la séance',
                files: [file.uri],
                dialogTitle: 'Partager la séance'
            });
        } catch (error) {
            // Android peut retourner "Share canceled" même après
            // un enregistrement réussi via le menu de partage.
            if (
                typeof error === 'object' &&
                error !== null &&
                'message' in error &&
                error.message === 'Share canceled'
            ) {
                return;
            }

            throw error;
        }
    }

  downloadSession(session: Session): void {
      if (session.id === null || this.downloadingId() !== null) {
          return;
      }

      this.downloadingId.set(session.id);

      this.sessionsService.export(session.id).subscribe({
          next: async response => {
              try {
                  const blob = response.body;

                  if (!blob || blob.size === 0) {
                      alert('Le fichier exporté est vide.');
                      return;
                  }

                  const disposition =
                      response.headers.get('Content-Disposition');

                  const rawFilename =
                      disposition?.match(/filename\*=UTF-8''([^;]+)/i)?.[1] ??
                      disposition?.match(/filename="?([^";]+)"?/i)?.[1] ??
                      'seance-' + session.id + '.xlsx';

                  let filename = decodeURIComponent(rawFilename)
                      .replace(/[\\/:*?"<>|]/g, '_');

                  if (!filename.toLowerCase().endsWith('.xlsx')) {
                      filename += '.xlsx';
                  }

                  if (Capacitor.isNativePlatform()) {
                      await this.downloadNative(blob, filename);
                  } else {
                      const url = URL.createObjectURL(blob);
                      const link = document.createElement('a');

                      link.href = url;
                      link.download = filename;

                      document.body.appendChild(link);
                      link.click();
                      link.remove();

                      setTimeout(() => URL.revokeObjectURL(url), 1000);
                  }

              } catch (error) {
                  console.error('Erreur export :', error);
                  alert('Impossible de télécharger la séance.');
              } finally {
                  this.downloadingId.set(null);
              }
          },

          error: error => {
              console.error('Erreur export :', error);
              this.downloadingId.set(null);
              alert('Impossible de télécharger la séance.');
          }
      });
  }

  duplicateSession(session: Session): void {
    if (session.id === null || this.duplicatingId() !== null) {
      return;
    }

    this.duplicatingId.set(session.id);
    this.error.set(null);

    this.sessionsService.clone(session.id).subscribe({
      next: (duplicate) => {
        this.sessions.update(items => [duplicate, ...items]);
        this.duplicatingId.set(null);
      },

      error: (error) => {
        console.error('Erreur duplication :', error);
        this.duplicatingId.set(null);
        alert('Impossible de dupliquer cette séance.');
      }
    });
  }
}
