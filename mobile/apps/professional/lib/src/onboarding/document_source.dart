import 'package:image_picker/image_picker.dart';

class PickedDocument {
  const PickedDocument(this.bytes, this.filename);

  final List<int> bytes;
  final String filename;
}

/// Where credential documents come from. Photos/scans only for now: PDF needs a file picker
/// whose publisher has been reviewed (see docs/06-delivery/phase-4-status.md).
abstract interface class DocumentSource {
  Future<PickedDocument?> pick();
}

class ImagePickerDocumentSource implements DocumentSource {
  const ImagePickerDocumentSource();

  @override
  Future<PickedDocument?> pick() async {
    final file = await ImagePicker().pickImage(
      source: ImageSource.gallery,
      maxWidth: 2400,
      imageQuality: 85,
      requestFullMetadata: false,
    );
    if (file == null) return null;
    final name = file.name.toLowerCase().endsWith('.png')
        ? file.name
        : '${file.name.split('.').first}.jpg';
    return PickedDocument(await file.readAsBytes(), name);
  }
}
