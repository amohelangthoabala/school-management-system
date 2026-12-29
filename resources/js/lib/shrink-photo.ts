/**
 * Make a phone photo of a document smaller before it is uploaded: at most
 * 1800px on the long side, as a JPEG. A 4MB camera photo becomes about
 * 300KB, which saves the parent's data and the school's space. PDFs, and
 * photos the browser can't read (HEIC outside Safari), go as they are.
 */
export async function shrinkPhoto(file: File, maxSide = 1800): Promise<File> {
    if (!file.type.startsWith('image/') || file.size < 400 * 1024) {
        return file;
    }

    try {
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(
            1,
            maxSide / Math.max(bitmap.width, bitmap.height),
        );
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas
            .getContext('2d')
            ?.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();

        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob(resolve, 'image/jpeg', 0.82),
        );

        if (!blob || blob.size >= file.size) {
            return file;
        }

        const name = file.name.replace(/\.[^.]+$/, '') + '.jpg';

        return new File([blob], name, { type: 'image/jpeg' });
    } catch {
        return file;
    }
}
